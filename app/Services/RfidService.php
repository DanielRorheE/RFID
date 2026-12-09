<?php

namespace App\Services;

use App\Models\Borrower;
use App\Models\Device;
use App\Models\Item;
use App\Models\Loan;
use App\Models\QrCheckoutRequest;
use App\Models\ScanEvent;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class RfidService
{
    /**
     * Headline numbers used by the dashboard and the live endpoint.
     *
     * @return array<string, int|float>
     */
    public function stats(): array
    {
        $totalItems = (int) Item::sum('quantity');
        $borrowedItems = Loan::active()->count();
        $availableItems = Item::where('status', 'available')->sum('quantity')
            - Item::where('status', 'available')->sum('damaged_quantity')
            - Loan::active()->whereHas('item', fn ($query) => $query->where('status', 'available'))->count();

        return [
            'total_items' => $totalItems,
            'available_items' => max(0, (int) $availableItems),
            'borrowed_items' => $borrowedItems,
            'maintenance_items' => (int) (
                Item::where('status', 'maintenance')->sum('quantity')
                + Item::where('status', '!=', 'maintenance')->sum('damaged_quantity')
            ),
            'active_loans' => Loan::active()->count(),
            'overdue_loans' => Loan::overdue()->count(),
            'total_borrowers' => Borrower::count(),
            'today_scans' => ScanEvent::where('created_at', '>=', now()->startOfDay())->count(),
            'today_borrows' => Loan::where('borrowed_at', '>=', now()->startOfDay())->count(),
            'today_returns' => Loan::whereNotNull('returned_at')->where('returned_at', '>=', now()->startOfDay())->count(),
            'utilization' => $totalItems > 0 ? round(($borrowedItems / $totalItems) * 100) : 0,
        ];
    }

    /**
     * A newest-first feed combining checkout/checkin records and raw kiosk scans.
     */
    public function activity(int $limit = 8): Collection
    {
        $loans = Loan::with(['item', 'borrower'])
            ->latest('borrowed_at')
            ->limit($limit)
            ->get()
            ->map(fn (Loan $loan): array => [
                'id' => 'loan-'.$loan->id,
                'title' => $loan->item?->name ?? 'Deleted item',
                'subtitle' => ($loan->borrower?->name ?? 'Unknown borrower').' · '.($loan->returned_at ? 'returned' : 'checked out'),
                'time' => $loan->returned_at ?? $loan->borrowed_at,
                'tone' => $loan->returned_at ? 'neutral' : ($loan->isOverdue() ? 'error' : 'info'),
            ]);

        $scans = ScanEvent::with('device')
            ->latest('created_at')
            ->limit($limit)
            ->get()
            ->map(fn (ScanEvent $scan): array => [
                'id' => 'scan-'.$scan->id,
                'title' => $scan->message,
                'subtitle' => strtoupper($scan->kind).' · '.($scan->device?->code ?? 'MANUAL'),
                'time' => $scan->created_at,
                'tone' => $scan->success ? 'success' : 'error',
            ]);

        return $loans->concat($scans)
            ->sortByDesc(fn (array $row) => $row['time']?->timestamp ?? 0)
            ->take($limit)
            ->values();
    }

    /**
     * Process one tag read from the kiosk and return the OLED/LED/Buzzer payload.
     *
     * Flow:
     *   1. Borrower tag -> remembers the borrower and waits for an item.
     *   2. Available item tag -> checks out the item to the active borrower.
     *   3. Borrowed item tag -> starts or confirms a timed return.
     *   4. Unknown tag -> returns its UID for explicit borrower/item registration.
     *
     * @return array<string, mixed>
     */
    public function handleScan(Device $device, string $uid): array
    {
        $uid = self::normalizeUid($uid);
        $uidCandidates = self::uidCandidates($uid);

        if ($uid === '') {
            return $this->response(false, 'error', 'No tag read', 'Place a card or item tag on the reader.', 'Scan again', 'unknown');
        }

        return DB::transaction(function () use ($device, $uid, $uidCandidates): array {
            $device = Device::query()->lockForUpdate()->findOrFail($device->id);
            $now = now();
            $debounceMilliseconds = (int) config('rfid.scan_debounce_milliseconds', 1800);

            if (
                $device->last_scan_uid === $uid
                && $device->last_scan_at
                && $device->last_scan_at->diffInMilliseconds($now) < $debounceMilliseconds
            ) {
                $device->forceFill(['last_seen_at' => $now])->save();
                $state = $this->scanState($device);
                $message = $state === 'RETURN_CONFIRMATION_PENDING'
                    ? 'Remove the item from the reader, wait about 2 seconds, then scan it again within the confirmation window.'
                    : 'Remove the tag and wait briefly before scanning again.';

                return $this->response(
                    true,
                    'info',
                    'Scan ignored',
                    $message,
                    'Ready',
                    'borrow',
                    ['ignored' => true, 'state' => $state],
                );
            }

            $this->clearExpiredBorrowerSession($device, $now);

            $device->forceFill([
                'last_scan_uid' => $uid,
                'last_scan_at' => $now,
                'last_seen_at' => $now,
            ])->save();

            $pendingLoan = $device->pendingReturnLoan()->with(['item', 'borrower'])->first();
            if ($device->pending_return_loan_id && (! $pendingLoan || ! $pendingLoan->isReturnPending())) {
                $pendingLoan?->update(['return_requested_at' => null]);
                $device->forceFill([
                    'pending_return_loan_id' => null,
                    'current_borrower_id' => null,
                    'mode' => 'borrow',
                ])->save();
                $pendingLoan = null;
            }

            if ($pendingLoan) {
                $isTaglessReturn = trim((string) $pendingLoan->item?->uid) === '';
                $confirmationUid = $isTaglessReturn
                    ? $pendingLoan->borrower?->tag_uid
                    : $pendingLoan->item?->uid;
                $pendingUidCandidates = self::uidCandidates((string) $confirmationUid);
                if (! in_array($uid, $pendingUidCandidates, true)) {
                    $this->log($device, $uid, 'return', 'reject', false, ($isTaglessReturn ? 'Wrong borrower card' : 'Wrong tag').' during return confirmation for '.$pendingLoan->item?->name, [
                        'item_id' => $pendingLoan->item_id,
                        'loan_id' => $pendingLoan->id,
                    ]);

                    return $this->response(
                        false,
                        'error',
                        $isTaglessReturn ? 'Wrong card scanned' : 'Wrong item scanned',
                        $isTaglessReturn
                            ? 'Scan the same borrower card again to confirm the return.'
                            : 'Scan '.$pendingLoan->item?->name.' again to confirm its return.',
                        $isTaglessReturn ? 'Scan the same borrower card' : 'Scan the same item',
                        'return',
                        ['item' => $pendingLoan->item?->name, 'state' => 'RETURN_CONFIRMATION_PENDING'],
                    );
                }

                $itemName = $pendingLoan->item?->name ?? 'Item';
                $borrowerName = $pendingLoan->borrower?->name ?? '';
                $pendingLoan->confirmReturn();
                $device->forceFill([
                    'pending_return_loan_id' => null,
                    'current_borrower_id' => null,
                    'mode' => 'borrow',
                ])->save();

                $this->log($device, $uid, 'return', 'checkin', true, 'Returned: '.$itemName.' by '.$borrowerName, [
                    'item_id' => $pendingLoan->item_id,
                    'borrower_id' => $pendingLoan->borrower_id,
                    'loan_id' => $pendingLoan->id,
                ]);

                return $this->response(
                    true,
                    'success',
                    'Item returned',
                    $itemName.' returned by '.$borrowerName,
                    'Ready for the next borrow',
                    'borrow',
                    [
                        'item' => $itemName,
                        'borrower' => $borrowerName,
                        'borrower_id' => $pendingLoan->borrower_id,
                        'loan_id' => $pendingLoan->id,
                        'state' => 'IDLE',
                    ],
                );
            }

            $qrCheckout = QrCheckoutRequest::query()
                ->where('device_id', $device->id)
                ->where('status', 'pending')
                ->where('expires_at', '>', $now)
                ->lockForUpdate()
                ->first();

            if ($qrCheckout) {
                $borrower = Borrower::all()->first(
                    fn (Borrower $candidate): bool => in_array(
                        self::normalizeUid((string) $candidate->tag_uid),
                        $uidCandidates,
                        true,
                    )
                );

                if (! $borrower) {
                    $returnItem = Item::all()->first(
                        fn (Item $candidate): bool => in_array(
                            self::normalizeUid((string) $candidate->uid),
                            $uidCandidates,
                            true,
                        )
                    );
                    if (! $returnItem || $returnItem->status !== 'borrowed') {
                        $this->log($device, $uid, 'borrower', 'reject', false, 'A registered borrower card is required to confirm the QR checkout.', [
                            'qr_checkout_id' => $qrCheckout->id,
                        ]);

                        return $this->response(
                            false,
                            'error',
                            'Scan registered borrower ID',
                            'Scan your registered borrower card to confirm the selected items.',
                            'Scan borrower ID',
                            'borrower',
                            ['state' => 'IDLE'],
                        );
                    }
                } else {
                    $borrower = Borrower::query()->lockForUpdate()->findOrFail($borrower->id);
                    $automaticReturn = $this->returnTaglessStockForBorrower($device, $uid, $borrower);
                    if ($automaticReturn !== null) {
                        return $automaticReturn;
                    }

                    if ($borrower->is_banned) {
                        $message = 'This borrower is banned from new checkouts.';
                        $this->log($device, $uid, 'borrower', 'reject', false, $message, [
                            'borrower_id' => $borrower->id,
                            'qr_checkout_id' => $qrCheckout->id,
                        ]);

                        return $this->response(
                            false,
                            'error',
                            'Borrower banned',
                            $message.' Existing items can still be returned.',
                            'Contact an administrator',
                            'borrower',
                            ['borrower_id' => $borrower->id, 'state' => 'IDLE'],
                        );
                    }

                    return $this->completeQrCheckout($device, $uid, $borrower, $qrCheckout, $now);
                }
            }

            $borrower = Borrower::all()->first(
                fn (Borrower $candidate): bool => in_array(
                    self::normalizeUid((string) $candidate->tag_uid),
                    $uidCandidates,
                    true,
                )
            );

            if ($borrower) {
                $borrower = Borrower::query()->lockForUpdate()->findOrFail($borrower->id);
                $device->forceFill([
                    'current_borrower_id' => $borrower->id,
                    'mode' => 'borrow',
                ])->save();

                $automaticReturn = $this->returnTaglessStockForBorrower($device, $uid, $borrower);
                if ($automaticReturn !== null) {
                    return $automaticReturn;
                }

                if ($borrower->is_banned) {
                    $device->forceFill([
                        'current_borrower_id' => null,
                        'mode' => 'borrow',
                    ])->save();
                    $message = 'This borrower is banned from new checkouts.';
                    $this->log($device, $uid, 'borrower', 'reject', false, $message, [
                        'borrower_id' => $borrower->id,
                    ]);

                    return $this->response(
                        false,
                        'error',
                        'Borrower banned',
                        $message.' Existing items can still be returned.',
                        'Contact an administrator',
                        'borrower',
                        ['borrower_id' => $borrower->id, 'state' => 'IDLE'],
                    );
                }

                $this->log($device, $uid, 'borrower', 'identify', true, 'Borrower identified: '.$borrower->name, [
                    'borrower_id' => $borrower->id,
                ]);

                $automaticCheckout = $this->checkoutTaglessStockForBorrower($device, $uid, $borrower, $now);
                if ($automaticCheckout !== null) {
                    return $automaticCheckout;
                }

                return $this->response(
                    true,
                    'info',
                    'Borrower identified',
                    $borrower->name.' | '.$borrower->code,
                    'Now scan the item',
                    'borrow',
                    [
                        'borrower' => $borrower->name,
                        'borrower_id' => $borrower->id,
                        'borrower_number' => $borrower->displayId(),
                        'borrower_code' => $borrower->code,
                        'card_uid' => $borrower->tag_uid,
                        'state' => 'AWAITING_ITEM_SCAN',
                    ],
                );
            }

            $item = Item::all()->first(
                fn (Item $candidate): bool => in_array(
                    self::normalizeUid((string) $candidate->uid),
                    $uidCandidates,
                    true,
                )
            );

            if (! $item) {
                if (! $device->current_borrower_id && $device->mode === 'borrow') {
                    $borrower = $this->registerBorrower($uid);
                    $device->forceFill([
                        'current_borrower_id' => $borrower->id,
                        'mode' => 'borrow',
                    ])->save();
                    $this->log($device, $uid, 'borrower', 'register', true, 'New card registered: '.$borrower->name, [
                        'borrower_id' => $borrower->id,
                    ]);

                    $automaticCheckout = $this->checkoutTaglessStockForBorrower($device, $uid, $borrower, $now);
                    if ($automaticCheckout !== null) {
                        return $automaticCheckout;
                    }

                    return $this->response(
                        true,
                        'info',
                        'Borrower registered',
                        $borrower->name.' | '.$borrower->code,
                        'Now scan the item',
                        'borrow',
                        [
                            'borrower' => $borrower->name,
                            'borrower_id' => $borrower->id,
                            'borrower_number' => $borrower->displayId(),
                            'borrower_code' => $borrower->code,
                            'card_uid' => $borrower->tag_uid,
                            'state' => 'AWAITING_ITEM_SCAN',
                        ],
                    );
                }

                $this->log($device, $uid, 'unknown', 'reject', false, 'Unknown tag: '.$uid, ['uid' => $uid]);

                return $this->response(
                    false,
                    'error',
                    'New RFID card detected',
                    'Tag '.$uid.' is not registered. Choose whether it belongs to a borrower or an item.',
                    'Register card',
                    'unknown',
                    [
                        'uid' => $uid,
                        'registration_required' => true,
                        'state' => $device->current_borrower_id ? 'AWAITING_ITEM_SCAN' : 'IDLE',
                    ],
                );
            }

            if ($item->status === 'borrowed') {
                $loan = $item->activeLoan();
                if (! $loan) {
                    $this->log($device, $uid, 'item', 'reject', false, 'No active loan for '.$item->name);

                    return $this->response(
                        false,
                        'error',
                        'Check-in failed',
                        'No active loan was found for this item.',
                        'Ask an administrator',
                        'return',
                        ['state' => $device->current_borrower_id ? 'AWAITING_ITEM_SCAN' : 'IDLE'],
                    );
                }

                $loan->requestReturn();
                $device->forceFill([
                    'pending_return_loan_id' => $loan->id,
                    'current_borrower_id' => null,
                    'mode' => 'return',
                ])->save();
                $this->log($device, $uid, 'return', 'request', true, 'Return confirmation pending: '.$item->name, [
                    'item_id' => $item->id,
                    'borrower_id' => $loan->borrower_id,
                    'loan_id' => $loan->id,
                ]);

                return $this->response(
                    true,
                    'info',
                    'Confirm return',
                    'Remove the item from the reader, wait about 2 seconds, then scan it again within '.config('rfid.return_confirm_seconds', 12).' seconds to confirm.',
                    'Scan the same item again',
                    'return',
                    ['item' => $item->name, 'state' => 'RETURN_CONFIRMATION_PENDING'],
                );
            }

            $activeBorrower = Borrower::query()->lockForUpdate()->find($device->current_borrower_id);
            if (! $activeBorrower) {
                $this->log($device, $uid, 'item', 'reject', false, 'No borrower scanned before '.$item->name);

                return $this->response(
                    false,
                    'error',
                    'Scan your card first',
                    'A borrower card is required before checkout.',
                    'Scan borrower card',
                    'borrow',
                    ['state' => 'IDLE'],
                );
            }

            if ($activeBorrower->is_banned) {
                $device->forceFill([
                    'current_borrower_id' => null,
                    'mode' => 'borrow',
                ])->save();
                $message = 'This borrower is banned from new checkouts.';
                $this->log($device, $uid, 'borrower', 'reject', false, $message, [
                    'borrower_id' => $activeBorrower->id,
                    'item_id' => $item->id,
                ]);

                return $this->response(
                    false,
                    'error',
                    'Borrower banned',
                    $message.' Existing items can still be returned.',
                    'Contact an administrator',
                    'borrower',
                    ['borrower_id' => $activeBorrower->id, 'item' => $item->name, 'state' => 'IDLE'],
                );
            }

            if (! $item->isAvailable()) {
                $this->log($device, $uid, 'item', 'reject', false, 'Unavailable item: '.$item->name);

                return $this->response(
                    false,
                    'error',
                    'Item unavailable',
                    $item->name.' cannot be borrowed right now.',
                    'Choose another item',
                    'borrow',
                    ['borrower' => $activeBorrower->name, 'state' => 'AWAITING_ITEM_SCAN'],
                );
            }

            $loan = Loan::create([
                'item_id' => $item->id,
                'borrower_id' => $activeBorrower->id,
                'borrowed_at' => $now,
                'due_at' => $now->copy()->addDays(config('rfid.loan_days')),
                'status' => 'active',
                'notes' => 'Kiosk checkout via '.$device->code,
            ]);

            $item->syncStatusFromLoans();
            $device->forceFill(['mode' => 'borrow'])->save();

            $this->log($device, $uid, 'item', 'checkout', true, 'Checked out: '.$item->name, [
                'item_id' => $item->id,
                'borrower_id' => $activeBorrower->id,
                'loan_id' => $loan->id,
            ]);

            return $this->response(
                true,
                'success',
                'Checkout complete',
                $item->name.' borrowed by '.$activeBorrower->name.'. Due in '.config('rfid.loan_days').' days.',
                'Scan another item',
                'borrow',
                [
                    'item' => $item->name,
                    'borrower' => $activeBorrower->name,
                    'borrower_id' => $activeBorrower->id,
                    'borrower_number' => $activeBorrower->displayId(),
                    'card_uid' => $activeBorrower->tag_uid,
                    'loan_id' => $loan->id,
                    'record_number' => 'BOR-'.str_pad((string) $loan->id, 6, '0', STR_PAD_LEFT),
                    'state' => 'AWAITING_ITEM_SCAN',
                ],
            );
        });
    }

    private function returnTaglessStockForBorrower(Device $device, string $uid, Borrower $borrower): ?array
    {
        $loan = Loan::query()
            ->with('item')
            ->where('borrower_id', $borrower->id)
            ->where('status', 'active')
            ->whereHas('item', fn ($query) => $query->whereNull('uid'))
            ->latest('borrowed_at')
            ->lockForUpdate()
            ->first();

        if (! $loan) {
            return null;
        }

        $itemName = $loan->item?->name ?? 'Item';
        $loan->requestReturn();
        $device->forceFill([
            'pending_return_loan_id' => $loan->id,
            'current_borrower_id' => null,
            'pending_item_id' => null,
            'pending_item_at' => null,
            'mode' => 'return',
        ])->save();
        $this->log($device, $uid, 'return', 'request', true, 'Return confirmation pending: '.$itemName, [
            'item_id' => $loan->item_id,
            'borrower_id' => $borrower->id,
            'loan_id' => $loan->id,
        ]);

        return $this->response(
            true,
            'info',
            'Confirm return',
            'To return '.$itemName.', wait about 2 seconds, then scan the same borrower card again within '.config('rfid.return_confirm_seconds', 12).' seconds to confirm.',
            'Scan the same borrower card again',
            'return',
            [
                'item' => $itemName,
                'borrower' => $borrower->name,
                'borrower_id' => $borrower->id,
                'loan_id' => $loan->id,
                'state' => 'RETURN_CONFIRMATION_PENDING',
            ],
        );
    }

    private function checkoutTaglessStockForBorrower(Device $device, string $uid, Borrower $borrower, Carbon $now): ?array
    {
        $stockItems = Item::query()
            ->whereNull('uid')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        if ($stockItems->isEmpty()) {
            return null;
        }

        if ($stockItems->count() !== 1) {
            $message = 'Automatic ID-only checkout requires exactly one inventory item with no RFID UID.';
            $this->log($device, $uid, 'borrower', 'reject', false, $message, ['borrower_id' => $borrower->id]);
            $device->forceFill(['current_borrower_id' => null, 'mode' => 'borrow'])->save();

            return $this->response(false, 'error', 'Stock setup required', $message, 'Ask an administrator', 'borrow', [
                'borrower' => $borrower->name,
                'borrower_id' => $borrower->id,
                'state' => 'IDLE',
            ]);
        }

        $item = $stockItems->first();
        if (! $item->isAvailable()) {
            $message = 'No units of '.$item->name.' are available right now.';
            $this->log($device, $uid, 'borrower', 'reject', false, $message, [
                'item_id' => $item->id,
                'borrower_id' => $borrower->id,
            ]);
            $device->forceFill(['current_borrower_id' => null, 'mode' => 'borrow'])->save();

            return $this->response(false, 'error', 'Item unavailable', $message, 'Try again later', 'borrow', [
                'item' => $item->name,
                'borrower' => $borrower->name,
                'borrower_id' => $borrower->id,
                'state' => 'IDLE',
            ]);
        }

        $loanDays = (int) config('rfid.auto_borrow_loan_days', 2);
        $loan = Loan::create([
            'item_id' => $item->id,
            'borrower_id' => $borrower->id,
            'borrowed_at' => $now,
            'due_at' => $now->copy()->addDays($loanDays),
            'status' => 'active',
            'notes' => 'Automatic borrower-card checkout via '.$device->code,
        ]);
        $item->syncStatusFromLoans();
        $device->forceFill([
            'current_borrower_id' => null,
            'pending_item_id' => null,
            'pending_item_at' => null,
            'mode' => 'borrow',
        ])->save();
        $this->log($device, $uid, 'borrower', 'checkout', true, 'Checked out: '.$item->name.' by '.$borrower->name, [
            'item_id' => $item->id,
            'borrower_id' => $borrower->id,
            'loan_id' => $loan->id,
        ]);

        return $this->response(
            true,
            'success',
            'Checkout complete',
            $item->name.' borrowed by '.$borrower->name.'. Due in '.$loanDays.' days.',
            'Borrow confirmed',
            'borrow',
            [
                'item' => $item->name,
                'borrower' => $borrower->name,
                'borrower_id' => $borrower->id,
                'borrower_number' => $borrower->displayId(),
                'card_uid' => $borrower->tag_uid,
                'loan_id' => $loan->id,
                'record_number' => 'BOR-'.str_pad((string) $loan->id, 6, '0', STR_PAD_LEFT),
                'state' => 'IDLE',
            ],
        );
    }

    private function completeQrCheckout(
        Device $device,
        string $uid,
        Borrower $borrower,
        QrCheckoutRequest $checkout,
        Carbon $now,
    ): array {
        $selections = collect($checkout->items ?? []);
        $items = Item::query()
            ->whereIn('id', $selections->pluck('item_id'))
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        foreach ($selections as $selection) {
            $item = $items->get($selection['item_id'] ?? null);
            $quantity = (int) ($selection['quantity'] ?? 0);

            if (! $item || $quantity < 1 || $item->availableQuantity() < $quantity) {
                $message = 'One or more selected items are no longer available. Please select items again.';
                $checkout->update([
                    'status' => 'failed',
                    'failure_message' => $message,
                ]);
                $this->log($device, $uid, 'borrower', 'reject', false, $message, [
                    'borrower_id' => $borrower->id,
                    'qr_checkout_id' => $checkout->id,
                ]);

                return $this->response(
                    false,
                    'error',
                    'Selected item unavailable',
                    $message,
                    'Choose items again',
                    'borrower',
                    ['borrower_id' => $borrower->id, 'state' => 'IDLE'],
                );
            }
        }

        $loanDays = (int) config('rfid.auto_borrow_loan_days', 2);
        $loanIds = [];
        $borrowedItems = [];

        foreach ($selections as $selection) {
            $item = $items->get($selection['item_id']);
            $quantity = (int) $selection['quantity'];
            for ($unit = 0; $unit < $quantity; $unit++) {
                $loan = Loan::create([
                    'item_id' => $item->id,
                    'borrower_id' => $borrower->id,
                    'borrowed_at' => $now,
                    'due_at' => $now->copy()->addDays($loanDays),
                    'status' => 'active',
                    'notes' => 'QR checkout via '.$device->code,
                ]);
                $loanIds[] = $loan->id;
            }

            $item->syncStatusFromLoans();
            $borrowedItems[] = [
                'item_id' => $item->id,
                'name' => $item->name,
                'quantity' => $quantity,
            ];
        }

        $checkout->update([
            'status' => 'completed',
            'borrower_id' => $borrower->id,
            'completed_at' => $now,
            'failure_message' => null,
        ]);
        $device->forceFill([
            'current_borrower_id' => null,
            'pending_item_id' => null,
            'pending_item_at' => null,
            'mode' => 'borrow',
        ])->save();

        $summary = collect($borrowedItems)
            ->map(fn (array $item): string => $item['quantity'].' × '.$item['name'])
            ->implode(', ');
        $this->log($device, $uid, 'borrower', 'checkout', true, 'QR checkout complete: '.$summary.' by '.$borrower->name, [
            'borrower_id' => $borrower->id,
            'loan_ids' => $loanIds,
            'qr_checkout_id' => $checkout->id,
        ]);

        return $this->response(
            true,
            'success',
            'Checkout complete',
            $summary.' borrowed by '.$borrower->name.'. Due in '.$loanDays.' days.',
            'Borrow confirmed',
            'borrow',
            [
                'borrower' => $borrower->name,
                'borrower_id' => $borrower->id,
                'borrower_number' => $borrower->displayId(),
                'items' => $borrowedItems,
                'loan_ids' => $loanIds,
                'state' => 'IDLE',
            ],
        );
    }

    private function registerBorrower(string $uid): Borrower
    {
        $shortUid = substr($uid, -8);
        $code = 'CARD-'.$shortUid;
        $suffix = 1;
        while (Borrower::where('code', $code)->exists()) {
            $code = 'CARD-'.$shortUid.'-'.(++$suffix);
        }

        return Borrower::create([
            'code' => $code,
            'name' => 'Card '.$shortUid,
            'tag_uid' => $uid,
            'type' => 'guest',
        ]);
    }

    public function expireKioskState(Device $device): Device
    {
        return DB::transaction(function () use ($device): Device {
            $device = Device::query()->lockForUpdate()->findOrFail($device->id);
            $loan = $device->pendingReturnLoan()->first();

            if ($device->pending_return_loan_id && (! $loan || ! $loan->isReturnPending())) {
                $loan?->update(['return_requested_at' => null]);
                $device->forceFill([
                    'pending_return_loan_id' => null,
                    'current_borrower_id' => null,
                    'mode' => 'borrow',
                ])->save();
            }

            $this->clearExpiredBorrowerSession($device, now());

            return $device->refresh();
        });
    }

    private function clearExpiredBorrowerSession(Device $device, Carbon $now): void
    {
        if (! $device->current_borrower_id || $device->pending_return_loan_id) {
            return;
        }

        $timeout = (int) config('rfid.borrower_session_timeout_seconds', 10);
        $lastSessionActivity = $device->scans()
            ->where('success', true)
            ->where(function ($query): void {
                $query->where(function ($query): void {
                    $query->where('kind', 'borrower')
                        ->whereIn('action', ['identify', 'register']);
                })->orWhere(function ($query): void {
                    $query->where('kind', 'item')
                        ->where('action', 'checkout');
                });
            })
            ->latest('id')
            ->first();

        if (! $lastSessionActivity?->created_at || $lastSessionActivity->created_at->lte($now->copy()->subSeconds($timeout))) {
            $device->forceFill([
                'current_borrower_id' => null,
                'mode' => 'borrow',
            ])->save();
        }
    }

    public function scanState(Device $device): string
    {
        $pendingLoan = $device->pendingReturnLoan;
        if ($pendingLoan && $pendingLoan->isReturnPending()) {
            return 'RETURN_CONFIRMATION_PENDING';
        }

        return $device->current_borrower_id ? 'AWAITING_ITEM_SCAN' : 'IDLE';
    }

    /**
     * Remove reader-specific separators and presentation prefixes.
     */
    public static function normalizeUid(string $uid): string
    {
        $uid = strtoupper(trim($uid));
        $uid = preg_replace('/^(UID|TAG|CARD|SCAN)\s*[:=#-]?\s*/', '', $uid) ?? $uid;

        return preg_replace('/[^A-Z0-9]/', '', $uid) ?? '';
    }

    /**
     * Build compatible representations for readers that emit decimal instead of
     * hexadecimal UIDs (for example, "0001234567" vs "01234567").
     */
    public static function uidCandidates(string $uid): array
    {
        $normalized = self::normalizeUid($uid);
        if ($normalized === '') {
            return [];
        }

        $candidates = [$normalized, ltrim($normalized, '0')];
        if (ctype_digit($normalized)) {
            $decimal = ltrim($normalized, '0');
            $decimal = $decimal === '' ? '0' : $decimal;
            $hex = self::decimalToHex($decimal);
            $candidates[] = $hex;
            $candidates[] = str_pad($hex, 8, '0', STR_PAD_LEFT);
        }

        return array_values(array_unique(array_filter($candidates)));
    }

    private static function decimalToHex(string $decimal): string
    {
        $hexDigits = '0123456789ABCDEF';
        $result = '';

        while ($decimal !== '0') {
            $quotient = '';
            $remainder = 0;
            for ($i = 0, $length = strlen($decimal); $i < $length; $i++) {
                $dividend = $remainder * 10 + intval($decimal[$i]);
                $part = intdiv($dividend, 16);
                if ($quotient !== '' || $part !== 0) {
                    $quotient .= (string) $part;
                }
                $remainder = $dividend % 16;
            }
            $quotient = ltrim($quotient, '0');
            $quotient = $quotient === '' ? '0' : $quotient;
            $decimal = $quotient;
            $result = $hexDigits[$remainder].$result;
        }

        return $result === '' ? '0' : strtoupper($result);
    }

    public function log(?Device $device, string $uid, string $kind, string $action, bool $success, string $message, ?array $meta = null): void
    {
        ScanEvent::create([
            'device_id' => $device?->id,
            'uid' => $uid,
            'kind' => $kind,
            'action' => $action,
            'success' => $success,
            'audio_event' => $this->audioEventForScan($kind, $action, $success),
            'message' => $message,
            'meta' => $meta,
            'created_at' => now(),
        ]);
    }

    private function audioEventForScan(string $kind, string $action, bool $success): ?string
    {
        if (! $success) {
            return 'ON_SCAN_ERROR';
        }

        return match ($kind.':'.$action) {
            'borrower:identify' => 'ON_USER_ID_SCANNED',
            'borrower:register' => 'ON_USER_ID_SCANNED',
            'borrower:checkout' => 'ON_BORROW_SUCCESS',
            'borrower:checkin' => 'ON_RETURN_SUCCESS',
            'item:checkout' => 'ON_BORROW_SUCCESS',
            'return:request' => 'ON_RETURN_FIRST_SCAN',
            'return:checkin' => 'ON_RETURN_SUCCESS',
            default => null,
        };
    }

    /**
     * Uniform payload consumed by the ESP32 firmware.
     *
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function response(bool $ok, string $tone, string $title, string $message, string $prompt, string $mode, array $extra = []): array
    {
        return array_merge([
            'ok' => $ok,
            'tone' => $tone,
            'title' => $title,
            'message' => $message,
            'prompt' => $prompt,
            'mode' => $mode,
            'audio_event' => $this->audioEventForResponse($title, $tone),
        ], $extra);
    }

    private function audioEventForResponse(string $title, string $tone): ?string
    {
        return match ($title) {
            'Borrower identified' => 'ON_USER_ID_SCANNED',
            'Borrower registered' => 'ON_USER_ID_SCANNED',
            'Checkout complete' => 'ON_BORROW_SUCCESS',
            'Confirm return' => 'ON_RETURN_FIRST_SCAN',
            'Item returned' => 'ON_RETURN_SUCCESS',
            default => $tone === 'error' ? 'ON_SCAN_ERROR' : null,
        };
    }
}
