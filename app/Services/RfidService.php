<?php

namespace App\Services;

use App\Models\Borrower;
use App\Models\Device;
use App\Models\Item;
use App\Models\Loan;
use App\Models\ScanEvent;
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
        $totalItems = Item::count();
        $borrowedItems = Item::where('status', 'borrowed')->count();

        return [
            'total_items' => $totalItems,
            'available_items' => Item::where('status', 'available')->count(),
            'borrowed_items' => $borrowedItems,
            'maintenance_items' => Item::where('status', 'maintenance')->count(),
            'active_loans' => Loan::active()->count(),
            'overdue_loans' => Loan::overdue()->count(),
            'total_borrowers' => Borrower::count(),
            'today_scans' => ScanEvent::where('created_at', '>=', now()->startOfDay())->count(),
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
     *   1. Borrower tag  -> remembers the borrower and switches to borrow mode.
     *   2. Item tag      -> checkout if a borrower is active, checkin otherwise.
     *   3. Unknown tag   -> rejected with a short explanation.
     *
     * @return array<string, mixed>
     */
    public function handleScan(Device $device, string $uid): array
    {
        $uid = self::normalizeUid($uid);
        $uidCandidates = self::uidCandidates($uid);

        if ($uid === '') {
            return $this->response(false, 'error', 'No tag read', 'Place a card on the reader.', 'Scan again', 'unknown');
        }

        $borrower = Borrower::all()->first(
            fn (Borrower $candidate): bool => in_array(
                self::normalizeUid($candidate->tag_uid),
                $uidCandidates,
                true,
            )
        );

        if ($borrower) {
            $device->forceFill([
                'current_borrower_id' => $borrower->id,
                'mode' => 'borrow',
            ])->save();

            $this->log($device, $uid, 'borrower', 'identify', true, 'Borrower identified: '.$borrower->name, [
                'borrower_id' => $borrower->id,
            ]);

            return $this->response(
                true,
                'info',
                'Borrower identified',
                $borrower->name.' | '.$borrower->code,
                'Now scan the item',
                'borrow',
                ['borrower' => $borrower->name],
            );
        }

        $item = Item::all()->first(
            fn (Item $candidate): bool => in_array(
                self::normalizeUid($candidate->uid),
                $uidCandidates,
                true,
            )
        );

        if (! $item) {
            $this->log($device, $uid, 'unknown', 'reject', false, 'Unknown tag: '.$uid, ['uid' => $uid]);

            return $this->response(false, 'error', 'Unknown tag', 'Tag '.$uid.' is not registered.', 'Try another tag', 'unknown');
        }

        if ($device->mode === 'return' || $item->status === 'borrowed') {
            return DB::transaction(function () use ($device, $item, $uid): array {
                $loan = $item->activeLoan();

                if (! $loan) {
                    $this->log($device, $uid, 'item', 'reject', false, 'No active loan for '.$item->name);

                    return $this->response(false, 'error', 'Checkin failed', 'No active loan found for this item.', 'Ask an administrator', 'return');
                }

                // Keep the original borrower for the Google Sheets RETURN log.
                $returnedBy = $loan->borrower?->name ?? '';

                $loan->markReturned();
                // Keep the stored mode in sync with the response so the next state poll
                // shows RETURN MODE instead of flipping back to BORROW MODE.
                $device->forceFill([
                    'current_borrower_id' => null,
                    'mode' => 'return',
                ])->save();

                $this->log($device, $uid, 'item', 'checkin', true, 'Returned: '.$item->name, [
                    'item_id' => $item->id,
                    'loan_id' => $loan->id,
                ]);

                return $this->response(
                    true,
                    'success',
                    'Item returned',
                    $item->name.' is back on the shelf.',
                    'Ready for next scan',
                    'return',
                    ['item' => $item->name, 'borrower' => $returnedBy],
                );
            });
        }

        $activeBorrower = $device->currentBorrower;

        if (! $activeBorrower) {
            $this->log($device, $uid, 'item', 'reject', false, 'No borrower scanned before '.$item->name);

            return $this->response(false, 'error', 'Scan your card first', 'A borrower card is required before checkout.', 'Scan borrower card', 'borrow');
        }

        if (! $item->isAvailable()) {
            $this->log($device, $uid, 'item', 'reject', false, 'Unavailable item: '.$item->name);

            return $this->response(false, 'error', 'Item unavailable', $item->name.' cannot be borrowed right now.', 'Choose another item', 'borrow');
        }

        return DB::transaction(function () use ($device, $item, $uid, $activeBorrower): array {
            Loan::create([
                'item_id' => $item->id,
                'borrower_id' => $activeBorrower->id,
                'borrowed_at' => now(),
                'due_at' => now()->addDays(config('rfid.loan_days')),
                'status' => 'active',
                'notes' => 'Kiosk checkout via '.$device->code,
            ]);

            $item->update(['status' => 'borrowed']);
            // A completed checkout ends the borrower session, matching the
            // firmware flow where a new ID tap is required for the next loan.
            $device->forceFill([
                'mode' => 'borrow',
                'current_borrower_id' => null,
            ])->save();

            $this->log($device, $uid, 'item', 'checkout', true, 'Checked out: '.$item->name, [
                'item_id' => $item->id,
                'borrower_id' => $activeBorrower->id,
            ]);

            return $this->response(
                true,
                'success',
                'Checkout complete',
                $item->name.' borrowed by '.$activeBorrower->name.'. Due in '.config('rfid.loan_days').' days.',
                'Scan another item',
                'borrow',
                ['item' => $item->name, 'borrower' => $activeBorrower->name],
            );
        });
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
            'message' => $message,
            'meta' => $meta,
            'created_at' => now(),
        ]);
    }

    /**
     * Uniform payload consumed by the ESP32 firmware.
     *
     * @param  array<string, string>  $extra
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
        ], $extra);
    }
}
