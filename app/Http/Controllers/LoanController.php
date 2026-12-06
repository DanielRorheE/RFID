<?php

namespace App\Http\Controllers;

use App\Models\Borrower;
use App\Models\Item;
use App\Models\Loan;
use App\Services\RfidService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

        $item = Item::findOrFail($data['item_id']);

        if (! $item->isAvailable()) {
            return back()->withInput()->with('error', 'That item is not available for checkout.');
        }

        $loan = Loan::create([
            'item_id' => $item->id,
            'borrower_id' => $data['borrower_id'],
            'borrowed_at' => now(),
            'due_at' => $data['due_at'],
            'notes' => $data['notes'],
            'status' => 'active',
        ]);

        $item->update(['status' => 'borrowed']);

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

    public function destroy(Loan $loan): RedirectResponse
    {
        if ($loan->status === 'active') {
            $loan->item?->update(['status' => 'available']);
        }

        $loan->delete();

        return back()->with('success', 'Loan record deleted.');
    }
}
