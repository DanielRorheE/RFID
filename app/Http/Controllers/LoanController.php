<?php

namespace App\Http\Controllers;

use App\Models\Borrower;
use App\Models\Item;
use App\Models\Loan;
use App\Services\RfidService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class LoanController extends Controller
{
    public function __construct(private readonly RfidService $rfid)
    {
    }

    public function index(Request $request): View
    {
        $status = (string) $request->input('status', 'active');

        $loans = Loan::with(['item', 'borrower'])
            ->when($status === 'active', fn ($q) => $q->where('status', 'active'))
            ->when($status === 'overdue', fn ($q) => $q->overdue())
            ->when($status === 'returned', fn ($q) => $q->where('status', 'returned'))
            ->when($status === 'all', fn ($q) => $q)
            ->latest('borrowed_at')
            ->paginate(15)
            ->withQueryString();

        return view('loans.index', compact('loans', 'status'));
    }

    public function create(): View
    {
        return view('loans.create', [
            'items' => Item::available()->orderBy('name')->get(),
            'borrowers' => Borrower::orderBy('name')->get(),
            'defaultDue' => now()->addDays(config('rfid.loan_days'))->format('Y-m-d\TH:i'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'item_id' => ['required', 'exists:items,id'],
            'borrower_id' => ['required', 'exists:borrowers,id'],
            'due_at' => ['required', 'date', 'after:now'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $borrower = Borrower::findOrFail($data['borrower_id']);
        if ($borrower->is_banned) {
            return back()->withInput()->with('error', 'Banned borrowers cannot check out new items.');
        }

        $item = Item::findOrFail($data['item_id']);

        if (! $item->isAvailable()) {
            return back()->withInput()->with('error', 'That item is not available for checkout.');
        }

        $loan = Loan::create([
            'item_id' => $item->id,
            'borrower_id' => $borrower->id,
            'borrowed_at' => now(),
            'due_at' => $data['due_at'],
            'notes' => $data['notes'],
            'status' => 'active',
        ]);

        $item->syncStatusFromLoans();

        $this->rfid->log(
            \App\Models\Device::first(),
            $item->uid ?? $item->code,
            'item',
            'checkout',
            true,
            'Manual checkout: '.$item->name,
            ['loan_id' => $loan->id],
        );

        return redirect()->route('loans.index')->with('success', 'Checkout recorded successfully.');
    }

    public function return(Loan $loan): RedirectResponse
    {
        if ($loan->status === 'returned') {
            return back()->with('error', 'This loan has already been returned.');
        }

        $loan->markReturned();

        $this->rfid->log(
            \App\Models\Device::first(),
            $loan->item?->uid ?? $loan->item?->code ?? '',
            'item',
            'checkin',
            true,
            'Manual return: '.$loan->item?->name,
            ['loan_id' => $loan->id],
        );

        return back()->with('success', 'Return recorded. Item is available again.');
    }

    public function markDamaged(Request $request, Loan $loan): RedirectResponse
    {
        $data = $request->validate([
            'damage_notes' => ['nullable', 'string', 'max:500'],
        ]);

        $result = DB::transaction(function () use ($loan, $data): string {
            $loan = Loan::query()->lockForUpdate()->findOrFail($loan->id);

            if ($loan->status !== 'returned') {
                return 'not_returned';
            }

            if ($loan->returned_damaged) {
                return 'already_marked';
            }

            $item = Item::query()->lockForUpdate()->find($loan->item_id);
            if (! $item) {
                return 'item_missing';
            }

            if ((int) $item->damaged_quantity >= (int) $item->quantity) {
                return 'no_undamaged_units';
            }

            $loan->update([
                'returned_damaged' => true,
                'damage_notes' => $data['damage_notes'] ?? null,
            ]);
            $item->update([
                'damaged_quantity' => (int) $item->damaged_quantity + 1,
                'condition' => 'poor',
            ]);
            $item->syncStatusFromLoans();

            $this->rfid->log(
                \App\Models\Device::first(),
                $item->uid ?? $item->code,
                'item',
                'damage',
                true,
                'Damage reported on returned item: '.$item->name,
                ['loan_id' => $loan->id, 'damage_notes' => $data['damage_notes'] ?? null],
            );

            return 'marked';
        });

        return match ($result) {
            'marked' => back()->with('success', 'Damage recorded. The damaged unit is no longer available for checkout.'),
            'not_returned' => back()->with('error', 'Damage can only be recorded after the item is returned.'),
            'already_marked' => back()->with('error', 'Damage has already been recorded for this return.'),
            'item_missing' => back()->with('error', 'The item record for this loan could not be found.'),
            'no_undamaged_units' => back()->with('error', 'All units of this inventory item are already marked damaged.'),
        };
    }

    public function destroy(Loan $loan): RedirectResponse
    {
        $item = $loan->item;
        $wasActive = $loan->status === 'active';
        $loan->delete();
        if ($wasActive) {
            $item?->syncStatusFromLoans();
        }

        return back()->with('success', 'Loan record deleted.');
    }
}
