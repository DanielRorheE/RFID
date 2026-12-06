@extends('layouts.app')

@section('title', $item->exists ? 'Edit item' : 'Add item')

@section('content')
    <div class="mx-auto max-w-3xl">
        <a href="{{ route('items.index') }}" class="mb-5 inline-flex items-center gap-2 text-sm font-medium text-slate-500 hover:text-indigo-600">← Back to items</a>

        <form method="POST" action="{{ $item->exists ? route('items.update', $item) : route('items.store') }}" class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
            @csrf
            @if ($item->exists) @method('PUT') @endif

            <h2 class="text-lg font-bold text-slate-900">{{ $item->exists ? 'Update asset details' : 'Register a new RFID asset' }}</h2>
            <p class="mt-1 text-sm text-slate-500">The RFID UID must match the UID written to the physical tag.</p>

            <div class="mt-8 grid gap-5 sm:grid-cols-2">
                <div>
                    <label for="name" class="mb-1.5 block text-sm font-semibold text-slate-700">Item name *</label>
                    <input id="name" name="name" value="{{ old('name', $item->name) }}" required class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm outline-none focus:border-indigo-500 focus:ring-4 focus:ring-indigo-100">
                </div>
                <div>
                    <label for="code" class="mb-1.5 block text-sm font-semibold text-slate-700">Asset code <span class="font-normal text-slate-400">(auto if blank)</span></label>
                    <input id="code" name="code" value="{{ old('code', $item->code) }}" placeholder="ITM-0009" class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm outline-none focus:border-indigo-500 focus:ring-4 focus:ring-indigo-100">
                </div>
                <div>
                    <label for="uid" class="mb-1.5 block text-sm font-semibold text-slate-700">RFID tag UID</label>
                    <input id="uid" name="uid" value="{{ old('uid', $item->uid) }}" placeholder="041A2B3C4D5E09" class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 font-mono text-sm uppercase outline-none focus:border-indigo-500 focus:ring-4 focus:ring-indigo-100">
                    <p class="mt-1.5 text-xs text-slate-400">Read the tag with the kiosk to capture its UID.</p>
                </div>
                <div>
                    <label for="category" class="mb-1.5 block text-sm font-semibold text-slate-700">Category</label>
                    <input id="category" name="category" value="{{ old('category', $item->category) }}" placeholder="Electronics" class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm outline-none focus:border-indigo-500 focus:ring-4 focus:ring-indigo-100">
                </div>
                <div>
                    <label for="location" class="mb-1.5 block text-sm font-semibold text-slate-700">Storage location</label>
                    <input id="location" name="location" value="{{ old('location', $item->location) }}" placeholder="Lab B / Bin 4" class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm outline-none focus:border-indigo-500 focus:ring-4 focus:ring-indigo-100">
                </div>
                <div>
                    <label for="acquired_at" class="mb-1.5 block text-sm font-semibold text-slate-700">Acquired on</label>
                    <input id="acquired_at" name="acquired_at" type="date" value="{{ old('acquired_at', $item->acquired_at?->format('Y-m-d')) }}" class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm outline-none focus:border-indigo-500 focus:ring-4 focus:ring-indigo-100">
                </div>
                <div>
                    <label for="status" class="mb-1.5 block text-sm font-semibold text-slate-700">Status</label>
                    <select id="status" name="status" class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm outline-none focus:border-indigo-500 focus:ring-4 focus:ring-indigo-100">
                        @foreach (['available', 'borrowed', 'maintenance', 'lost'] as $option)
                            <option value="{{ $option }}" @selected(old('status', $item->status ?? 'available') === $option)>{{ ucfirst($option) }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="condition" class="mb-1.5 block text-sm font-semibold text-slate-700">Condition</label>
                    <select id="condition" name="condition" class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm outline-none focus:border-indigo-500 focus:ring-4 focus:ring-indigo-100">
                        @foreach (['excellent', 'good', 'fair', 'poor'] as $option)
                            <option value="{{ $option }}" @selected(old('condition', $item->condition ?? 'good') === $option)>{{ ucfirst($option) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="sm:col-span-2">
                    <label for="description" class="mb-1.5 block text-sm font-semibold text-slate-700">Notes</label>
                    <textarea id="description" name="description" rows="3" class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm outline-none focus:border-indigo-500 focus:ring-4 focus:ring-indigo-100">{{ old('description', $item->description) }}</textarea>
                </div>
            </div>

            <div class="mt-8 flex gap-3 border-t border-slate-100 pt-6">
                <button type="submit" class="rounded-lg bg-indigo-600 px-5 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-indigo-700">{{ $item->exists ? 'Save changes' : 'Register item' }}</button>
                <a href="{{ route('items.index') }}" class="rounded-lg border border-slate-300 px-5 py-2.5 text-sm font-semibold text-slate-600 hover:bg-slate-50">Cancel</a>
            </div>
        </form>
    </div>
@endsection
