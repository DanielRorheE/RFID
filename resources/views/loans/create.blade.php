@extends('layouts.app')

@section('title', 'Manual checkout')

@section('content')
    <div class="mx-auto max-w-3xl">
        <a href="{{ route('loans.index') }}" class="mb-5 inline-flex items-center gap-2 text-sm font-medium text-slate-500 hover:text-indigo-600">← Back to loans</a>

        <form method="POST" action="{{ route('loans.store') }}" class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
            @csrf

            <h2 class="text-lg font-bold text-slate-900">Manual checkout</h2>
            <p class="mt-1 text-sm text-slate-500">Use this when an RFID tag cannot be read. Normal checkouts happen at the kiosk.</p>

            <div class="mt-8 grid gap-5 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <label for="item_id" class="mb-1.5 block text-sm font-semibold text-slate-700">Available item *</label>
                    <select id="item_id" name="item_id" required class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm outline-none focus:border-indigo-500 focus:ring-4 focus:ring-indigo-100">
                        <option value="">Select an item…</option>
                        @foreach ($items as $item)
                            <option value="{{ $item->id }}" @selected(old('item_id') == $item->id)>{{ $item->name }} ({{ $item->code }})</option>
                        @endforeach
                    </select>
                    @if ($items->isEmpty())<p class="mt-1.5 text-xs text-rose-600">No available items. Check in an item first.</p>@endif
                </div>
                <div class="sm:col-span-2">
                    <label for="borrower_id" class="mb-1.5 block text-sm font-semibold text-slate-700">Borrower *</label>
                    <select id="borrower_id" name="borrower_id" required class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm outline-none focus:border-indigo-500 focus:ring-4 focus:ring-indigo-100">
                        <option value="">Select a borrower…</option>
                        @foreach ($borrowers as $borrower)
                            <option value="{{ $borrower->id }}" @selected(old('borrower_id') == $borrower->id)>{{ $borrower->name }} ({{ $borrower->code }})</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="due_at" class="mb-1.5 block text-sm font-semibold text-slate-700">Due date *</label>
                    <input id="due_at" name="due_at" type="datetime-local" required value="{{ old('due_at', $defaultDue) }}" class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm outline-none focus:border-indigo-500 focus:ring-4 focus:ring-indigo-100">
                </div>
                <div>
                    <label for="notes" class="mb-1.5 block text-sm font-semibold text-slate-700">Notes</label>
                    <input id="notes" name="notes" value="{{ old('notes') }}" placeholder="Optional reason" class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm outline-none focus:border-indigo-500 focus:ring-4 focus:ring-indigo-100">
                </div>
            </div>

            <div class="mt-8 flex gap-3 border-t border-slate-100 pt-6">
                <button type="submit" class="rounded-lg bg-indigo-600 px-5 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-indigo-700" @if ($items->isEmpty()) disabled @endif>Record checkout</button>
                <a href="{{ route('loans.index') }}" class="rounded-lg border border-slate-300 px-5 py-2.5 text-sm font-semibold text-slate-600 hover:bg-slate-50">Cancel</a>
            </div>
        </form>
    </div>
@endsection
