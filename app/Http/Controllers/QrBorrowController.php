<?php

namespace App\Http\Controllers;

use App\Models\Device;
use App\Models\Item;
use App\Models\QrCheckoutRequest;
use App\Services\RfidService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class QrBorrowController extends Controller
{
    public function __construct(private readonly RfidService $rfid)
    {
    }

    public function index(): View
    {
        $items = Item::query()
            ->where('status', 'available')
            ->withCount(['loans as active_loans_count' => fn ($query) => $query->where('status', 'active')])
            ->orderBy('name')
            ->get()
            ->map(function (Item $item): Item {
                $availableQuantity = max(
                    0,
                    (int) $item->quantity
                        - (int) $item->damaged_quantity
                        - (int) $item->active_loans_count,
                );
                $item->setAttribute('available_quantity', $availableQuantity);

                return $item;
            })
            ->filter(fn (Item $item): bool => $item->available_quantity > 0)
            ->values();

        return view('qr-borrow.index', compact('items'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'items' => ['required', 'array'],
            'items.*' => ['required', 'integer', 'min:0', 'max:20'],
        ]);
        $selections = [];

        foreach ($data['items'] as $itemId => $quantity) {
            if (! ctype_digit((string) $itemId) || (int) $itemId < 1) {
                return back()->withErrors(['items' => 'Choose valid inventory items.'])->withInput();
            }

            if ((int) $quantity > 0) {
                $selections[(int) $itemId] = (int) $quantity;
            }
        }

        if ($selections === []) {
            return back()->withErrors(['items' => 'Select at least one item to continue.'])->withInput();
        }
        if (array_sum($selections) > 20) {
            return back()->withErrors(['items' => 'A checkout can include up to 20 units. Please reduce the quantities.'])->withInput();
        }

        $device = Device::query()->where('is_active', true)->orderBy('id')->first();
        if (! $device) {
            return back()->withErrors(['items' => 'The borrowing reader is not available right now.'])->withInput();
        }

        $this->rfid->expireKioskState($device);

        $result = DB::transaction(function () use ($selections, $device): array {
            $device = Device::query()->lockForUpdate()->findOrFail($device->id);

            if ($device->pending_return_loan_id || $device->current_borrower_id) {
                return ['error' => 'The reader is busy. Please wait a moment, then confirm your selection again.'];
            }

            QrCheckoutRequest::query()
                ->where('device_id', $device->id)
                ->where('status', 'pending')
                ->where('expires_at', '<=', now())
                ->update(['status' => 'expired']);

            $pending = QrCheckoutRequest::query()
                ->where('device_id', $device->id)
                ->where('status', 'pending')
                ->where('expires_at', '>', now())
                ->lockForUpdate()
                ->exists();
            if ($pending) {
                return ['error' => 'Another borrower is waiting to scan an ID. Please wait for the reader to become available.'];
            }

            $items = Item::query()
                ->whereIn('id', array_keys($selections))
                ->lockForUpdate()
                ->get()
                ->keyBy('id');
            foreach ($selections as $itemId => $quantity) {
                $item = $items->get($itemId);
                if (! $item || $item->availableQuantity() < $quantity) {
                    return ['error' => 'One or more selected items are no longer available in the requested quantity. Please update your selection.'];
                }
            }

            $checkout = QrCheckoutRequest::create([
                'device_id' => $device->id,
                'token' => Str::random(64),
                'items' => collect($selections)->map(fn (int $quantity, int $itemId): array => [
                    'item_id' => $itemId,
                    'quantity' => $quantity,
                ])->values()->all(),
                'status' => 'pending',
                'expires_at' => now()->addSeconds((int) config('rfid.qr_checkout_timeout_seconds', 300)),
            ]);

            return ['checkout' => $checkout];
        });

        if (isset($result['error'])) {
            return back()->withErrors(['items' => $result['error']])->withInput();
        }

        return redirect()->route('qr-borrow.status-page', $result['checkout']->token);
    }

    public function show(string $token): Response
    {
        $checkout = $this->findCheckout($token);
        $this->expireIfNeeded($checkout);
        $items = $this->selectedItems($checkout);

        return response()
            ->view('qr-borrow.status', compact('checkout', 'items'))
            ->header('Cache-Control', 'no-store, private');
    }

    public function status(string $token): JsonResponse
    {
        $checkout = $this->findCheckout($token);
        $this->expireIfNeeded($checkout);

        return response()->json([
            'status' => $checkout->status,
            'message' => $checkout->failure_message,
            'borrower' => $checkout->borrower?->name,
            'items' => $this->selectedItems($checkout),
        ])->header('Cache-Control', 'no-store, private');
    }

    private function findCheckout(string $token): QrCheckoutRequest
    {
        return QrCheckoutRequest::query()
            ->with('borrower:id,name')
            ->where('token', $token)
            ->firstOrFail();
    }

    private function expireIfNeeded(QrCheckoutRequest $checkout): void
    {
        if ($checkout->status === 'pending' && $checkout->expires_at->isPast()) {
            $checkout->update(['status' => 'expired']);
            $checkout->refresh();
        }
    }

    /**
     * @return array<int, array{name: string, quantity: int}>
     */
    private function selectedItems(QrCheckoutRequest $checkout): array
    {
        $selections = collect($checkout->items ?? []);
        $items = Item::query()
            ->whereIn('id', $selections->pluck('item_id'))
            ->get()
            ->keyBy('id');

        return $selections
            ->map(function (array $selection) use ($items): ?array {
                $item = $items->get($selection['item_id']);
                if (! $item) {
                    return null;
                }

                return [
                    'name' => $item->name,
                    'quantity' => (int) $selection['quantity'],
                ];
            })
            ->filter()
            ->values()
            ->all();
    }
}
