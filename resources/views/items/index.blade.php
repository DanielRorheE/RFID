@extends('layouts.app')

@section('title', 'Items')

@section('content')
    <div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <p class="text-sm text-slate-500">{{ $items->total() }} inventory records in the register.</p>
            <p class="mt-1 text-xs text-slate-400">Items with no RFID UID can be borrowed and returned by scanning borrower cards only.</p>
        </div>
        <a href="{{ route('items.create') }}" class="inline-flex items-center gap-2 self-start rounded-lg bg-orange-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-orange-700">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="h-4 w-4"><path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14M5 12h14"/></svg>
            Add item
        </a>
    </div>

    <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <form method="GET" class="flex flex-col gap-3 border-b border-slate-100 p-4 sm:flex-row">
            <div class="relative flex-1">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="pointer-events-none absolute left-3 top-3 h-4 w-4 text-slate-400"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                <input type="text" name="search" value="{{ $search }}" placeholder="Search name, code or RFID UID…"
                       class="w-full rounded-lg border border-slate-300 py-2.5 pl-9 pr-3 text-sm outline-none focus:border-orange-500 focus:ring-4 focus:ring-orange-100">
            </div>
            <select name="status" class="rounded-lg border border-slate-300 px-3 py-2.5 text-sm outline-none focus:border-orange-500 focus:ring-4 focus:ring-orange-100">
                <option value="">All statuses</option>
                @foreach (['available', 'borrowed', 'maintenance', 'lost'] as $option)
                    <option value="{{ $option }}" @selected($status === $option)>{{ ucfirst($option) }}</option>
                @endforeach
            </select>
            <button class="rounded-lg bg-orange-600 px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-orange-700">Filter</button>
        </form>

        <div class="overflow-x-auto">
            <table class="w-full min-w-[760px] text-left text-sm">
                <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wider text-slate-500">
                    <tr>
                        <th class="px-6 py-3">Asset</th>
                        <th class="px-6 py-3">Stock</th>
                        <th class="px-6 py-3">RFID UID</th>
                        <th class="px-6 py-3">Category</th>
                        <th class="px-6 py-3">Location</th>
                        <th class="px-6 py-3">Status</th>
                        <th class="px-6 py-3 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($items as $item)
                        @php
                            $badges = [
                                'available' => 'bg-emerald-50 text-emerald-700',
                                'borrowed' => 'bg-amber-50 text-amber-700',
                                'maintenance' => 'bg-slate-100 text-slate-600',
                                'lost' => 'bg-rose-50 text-rose-700',
                            ];
                        @endphp
                        <tr class="transition hover:bg-slate-50/70">
                            <td class="px-6 py-4">
                                <p class="font-semibold text-slate-800">{{ $item->name }}</p>
                                <p class="mt-0.5 text-xs text-slate-400">{{ $item->code }}</p>
                            </td>
                            <td class="px-6 py-4 text-slate-600">{{ $item->availableQuantity() }} / {{ $item->quantity }} available</td>
                            <td class="px-6 py-4"><code class="rounded bg-slate-100 px-2 py-1 font-mono text-xs text-slate-600">{{ $item->uid ?? '—' }}</code></td>
                            <td class="px-6 py-4 text-slate-600">{{ $item->category ?? '—' }}</td>
                            <td class="px-6 py-4 text-slate-600">{{ $item->location ?? '—' }}</td>
                            <td class="px-6 py-4">
                                <span class="rounded-full px-2.5 py-1 text-xs font-bold {{ $badges[$item->status] ?? 'bg-slate-100 text-slate-600' }}">{{ ucfirst($item->status) }}</span>
                            </td>
                            <td class="px-6 py-4">
                                <div class="flex justify-end gap-2">
                                    <a href="{{ route('items.edit', $item) }}" class="rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-semibold text-slate-600 hover:bg-white hover:text-indigo-600">Edit</a>
                                    <form method="POST" action="{{ route('items.destroy', $item) }}" onsubmit="return confirm('Delete this item?')">
                                        @csrf @method('DELETE')
                                        <button class="rounded-lg border border-rose-100 px-3 py-1.5 text-xs font-semibold text-rose-600 hover:bg-rose-50">Delete</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-6 py-14 text-center text-sm text-slate-400">No items match your filters.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-slate-100 px-6 py-4">{{ $items->links() }}</div>
    </div>
@endsection
