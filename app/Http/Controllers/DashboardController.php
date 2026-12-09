<?php

namespace App\Http\Controllers;

use App\Models\AudioAnnouncement;
use App\Models\Borrower;
use App\Models\Device;
use App\Models\Item;
use App\Models\Loan;
use App\Models\ScanEvent;
use App\Services\RfidService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(private readonly RfidService $rfid)
    {
    }

    public function index(): View
    {
        $device = $this->primaryDevice();
        if ($device) {
            $device = $this->rfid->expireKioskState($device);
        }
        $currentBorrower = $device?->currentBorrower;
        $audioEvents = config('rfid.audio_events');
        $audioAnnouncements = AudioAnnouncement::query()
            ->whereIn('event_key', array_keys($audioEvents))
            ->get()
            ->keyBy('event_key');
        $audioUrls = $audioAnnouncements->mapWithKeys(fn (AudioAnnouncement $announcement): array => [
            $announcement->event_key => route('audio-announcements.play', $announcement->event_key),
        ]);
        $scanCursor = (int) (ScanEvent::max('id') ?? 0);
        $scanState = $device ? $this->rfid->scanState($device) : 'IDLE';
        $todayBorrows = Loan::query()->whereDate('borrowed_at', today())->count();
        $inventoryItems = Item::query()
            ->withCount(['loans as active_loans_count' => fn ($query) => $query->where('status', 'active')])
            ->orderBy('name')
            ->get();
        $totalUnits = (int) $inventoryItems->sum('quantity');
        $availableUnits = $inventoryItems->sum(fn (Item $item): int => $item->status === 'available'
            ? max(0, (int) $item->quantity - (int) $item->damaged_quantity - (int) $item->active_loans_count)
            : 0);
        $activeLoans = Loan::query()->where('status', 'active')->count();
        $recentBorrows = $this->recentBorrowings();
        $borrowers = Borrower::query()
            ->withCount(['loans as active_loans_count' => fn ($query) => $query->where('status', 'active')])
            ->latest('id')
            ->limit(8)
            ->get();
        $borrowerCount = Borrower::count();
        $bannedBorrowerCount = Borrower::where('is_banned', true)->count();
        $unknownUid = session('unknown_uid');

        return view('dashboard', compact(
            'device',
            'currentBorrower',
            'audioEvents',
            'audioAnnouncements',
            'audioUrls',
            'scanCursor',
            'scanState',
            'todayBorrows',
            'inventoryItems',
            'totalUnits',
            'availableUnits',
            'activeLoans',
            'recentBorrows',
            'borrowers',
            'borrowerCount',
            'bannedBorrowerCount',
            'unknownUid',
        ));
    }

    /**
     * Operator fallback when the RFID reader is unavailable: enter one borrower
     * card or item UID and run the same scan transition as a physical tap.
     */
    public function manualScan(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'uid' => ['required', 'string', 'max:50'],
        ]);

        $device = $this->primaryDevice();

        if (! $device) {
            return back()->with('error', 'No reader is registered yet.');
        }

        $result = $this->rfid->handleScan($device, $data['uid']);
        $message = trim(($result['title'] ?? 'Scan').' — '.($result['message'] ?? ''), ' —');

        $redirect = back()->with($result['ok'] ? 'success' : 'error', $message);
        if ($result['registration_required'] ?? false) {
            $redirect->with('unknown_uid', $result['uid']);
        }

        return $redirect;
    }

    public function live(Request $request): JsonResponse
    {
        $device = $this->primaryDevice();
        if ($device) {
            $device = $this->rfid->expireKioskState($device);
        }

        $data = $request->validate([
            'after_scan_id' => ['nullable', 'integer', 'min:0'],
        ]);
        $afterScanId = (int) ($data['after_scan_id'] ?? 0);
        $currentBorrower = $device?->currentBorrower;
        $scanEvents = ScanEvent::query()
            ->where('id', '>', $afterScanId)
            ->orderBy('id')
            ->limit(50)
            ->get(['id', 'uid', 'kind', 'action', 'audio_event', 'message', 'success']);
        $borrowerLoanCounts = Borrower::query()
            ->withCount(['loans as active_loans_count' => fn ($query) => $query->where('status', 'active')])
            ->latest('id')
            ->limit(8)
            ->get()
            ->map(fn (Borrower $borrower): array => [
                'id' => $borrower->id,
                'active_loans_count' => $borrower->active_loans_count,
            ])
            ->values();
        $activeLoans = Loan::query()->where('status', 'active')->count();

        return response()->json([
            'stats' => $this->rfid->stats(),
            'activity' => $this->rfid->activity(10)->map(fn (array $row): array => [
                'id' => $row['id'],
                'title' => $row['title'],
                'subtitle' => $row['subtitle'],
                'time' => $row['time']?->diffForHumans(),
                'tone' => $row['tone'],
            ]),
            'station' => [
                'online' => $device?->isOnline() ?? false,
                'scan_state' => $device ? $this->rfid->scanState($device) : 'IDLE',
                'current_borrower' => $currentBorrower ? [
                    'id' => $currentBorrower->id,
                    'number' => $currentBorrower->displayId(),
                    'name' => $currentBorrower->name,
                    'code' => $currentBorrower->code,
                    'card_uid' => $currentBorrower->tag_uid,
                ] : null,
            ],
            'active_loans' => $activeLoans,
            'today_borrows' => Loan::query()->whereDate('borrowed_at', today())->count(),
            'borrowers' => $borrowerLoanCounts,
            'recent_borrows' => $this->recentBorrowings(),
            'scan_events' => $scanEvents->map(fn (ScanEvent $event): array => [
                'id' => $event->id,
                'uid' => $event->uid,
                'audio_event' => $event->audio_event,
                'message' => $event->message,
                'success' => $event->success,
                'registration_required' => $event->kind === 'unknown' && $event->action === 'reject',
            ]),
            'scan_cursor' => $scanEvents->isNotEmpty()
                ? (int) $scanEvents->last()->id
                : $afterScanId,
        ]);
    }

    private function primaryDevice(): ?Device
    {
        return Device::orderBy('id')->first();
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function recentBorrowings(): Collection
    {
        return Loan::query()
            ->with([
                'borrower:id,code,name,tag_uid',
                'item:id,name',
            ])
            ->latest('borrowed_at')
            ->limit(10)
            ->get()
            ->map(fn (Loan $loan): array => [
                'id' => $loan->id,
                'record_number' => 'BOR-'.str_pad((string) $loan->id, 6, '0', STR_PAD_LEFT),
                'borrower_id' => $loan->borrower_id,
                'borrower_number' => $loan->borrower?->displayId(),
                'borrower_name' => $loan->borrower?->name ?? 'Unknown borrower',
                'borrower_code' => $loan->borrower?->code ?? 'N/A',
                'card_uid' => $loan->borrower?->tag_uid ?? 'N/A',
                'item_name' => $loan->item?->name ?? 'Deleted item',
                'time' => $loan->borrowed_at?->diffForHumans(),
                'borrowed_at' => $loan->borrowed_at?->toIso8601String(),
                'due_at' => $loan->due_at?->toIso8601String(),
                'status' => $loan->status,
            ])
            ->values();
    }

}
