@extends('layouts.app')

@section('title', 'Loans')

@section('content')
    <div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <p class="text-sm text-slate-500">Checkout and return records from the kiosk and manual console.</p>
            <p class="mt-1 text-xs text-slate-400">Overdue items are highlighted automatically.</p>
        </div>
        <a href="{{ route('loans.create') }}" class="inline-flex items-center gap-2 self-start rounded-lg bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-indigo-700">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="h-4 w-4"><path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14M5 12h14"/></svg>
            Manual checkout
        </a>
    </div>

    <div class="mb-4 flex flex-wrap gap-2">
        @foreach (['active' => 'Active', 'overdue' => 'Overdue', 'returned' => 'Returned', 'all' => 'All'] as $key => $label)
            <a href="{{ route('loans.index', ['status' => $key]) }}" class="rounded-full px-4 py-2 text-sm font-semibold transition {{ $status === $key ? 'bg-slate-900 text-white' : 'bg-white text-slate-600 border border-slate-200 hover:bg-slate-50' }}">{{ $label }}</a>
        @endforeach
    </div>

    <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[820px] text-left text-sm">
                <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wider text-slate-500">
                    <tr>
                        <th class="px-6 py-3">Item</th>
                        <th class="px-6 py-3">Borrower</th>
                        <th class="px-6 py-3">Checked out</th>
                        <th class="px-6 py-3">Due</th>
                        <th class="px-6 py-3">Status</th>
                        <th class="px-6 py-3 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($loans as $loan)
                        <tr class="transition hover:bg-slate-50/70">
                            <td class="px-6 py-4">
                                <p class="font-semibold text-slate-800">{{ $loan->item?->name ?? 'Deleted item' }}</p>
                                <p class="mt-0.5 text-xs text-slate-400">{{ $loan->item?->code }}</p>
                            </td>
                            <td class="px-6 py-4">
                                <p class="font-medium text-slate-700">{{ $loan->borrower?->name ?? 'Deleted borrower' }}</p>
                                <p class="mt-0.5 text-xs text-slate-400">ID {{ $loan->borrower?->displayId() ?? '—' }} · {{ $loan->borrower?->code }}</p>
                            </td>
                            <td class="px-6 py-4 text-slate-600">{{ $loan->borrowed_at?->format('M d, Y H:i') }}</td>
                            <td class="px-6 py-4 {{ $loan->isOverdue() ? 'font-semibold text-rose-600' : 'text-slate-600' }}">{{ $loan->due_at?->format('M d, Y H:i') }}</td>
                            <td class="px-6 py-4">
                                @if ($loan->status === 'returned')
                                    <span class="rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-bold text-emerald-700">Returned</span>
                                    @if ($loan->returned_damaged)
                                        <span class="ml-1 rounded-full bg-amber-50 px-2.5 py-1 text-xs font-bold text-amber-800">Damaged</span>
                                    @endif
                                @elseif ($loan->isOverdue())
                                    <span class="rounded-full bg-rose-50 px-2.5 py-1 text-xs font-bold text-rose-700">Overdue</span>
                                @else
                                    <span class="rounded-full bg-indigo-50 px-2.5 py-1 text-xs font-bold text-indigo-700">Active</span>
                                @endif
                            </td>
                            <td class="px-6 py-4">
                                <div class="flex justify-end gap-2">
                                    @if ($loan->status !== 'returned')
                                        <form method="POST" action="{{ route('loans.return', $loan) }}">
                                            @csrf
                                            <button class="rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-emerald-700">Check in</button>
                                        </form>
                                    @elseif ($loan->returned_damaged)
                                        <span class="max-w-40 text-right text-xs text-slate-500">{{ $loan->damage_notes ?: 'Damage recorded' }}</span>
                                    @else
                                        <details class="text-right">
                                            <summary class="cursor-pointer rounded-lg border border-amber-200 px-3 py-1.5 text-xs font-semibold text-amber-800 hover:bg-amber-50">Report damage</summary>
                                            <form method="POST" action="{{ route('loans.damage', $loan) }}" class="mt-2 flex flex-col items-end gap-2">
                                                @csrf
                                                <label class="sr-only" for="damage-notes-{{ $loan->id }}">Damage note (optional)</label>
                                                <input id="damage-notes-{{ $loan->id }}" name="damage_notes" maxlength="500" placeholder="Damage note (optional)" class="w-48 rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs">
                                                <button class="rounded-lg bg-amber-700 px-3 py-1.5 text-xs font-semibold text-white hover:bg-amber-800">Save damage report</button>
                                            </form>
                                        </details>
                                    @endif
                                    <form method="POST" action="{{ route('loans.destroy', $loan) }}" onsubmit="return confirm('Delete this loan record?')">
                                        @csrf @method('DELETE')
                                        <button class="rounded-lg border border-rose-100 px-3 py-1.5 text-xs font-semibold text-rose-600 hover:bg-rose-50">Delete</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-6 py-14 text-center text-sm text-slate-400">No loans in this view.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-slate-100 px-6 py-4">{{ $loans->links() }}</div>
    </div>
@endsection
