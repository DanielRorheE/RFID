@extends('layouts.public')

@section('title', 'Choose items')

@section('content')
    <header class="mb-8">
        <p class="text-xs font-bold uppercase tracking-[0.2em] text-orange-800">Borrowing kiosk</p>
        <h1 class="mt-2 text-3xl font-bold tracking-tight text-slate-900">Choose items to borrow</h1>
        <p class="mt-3 max-w-2xl text-sm leading-6 text-slate-600">Select up to 20 units, confirm your selection, then scan your registered borrower ID at the reader. Item tags are not needed for this checkout.</p>
    </header>

    @if ($items->isNotEmpty())
        <form method="POST" action="{{ route('qr-borrow.store') }}" class="space-y-5">
            @csrf
            <div class="grid gap-4 sm:grid-cols-2">
                @foreach ($items as $item)
                    <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <h2 class="font-bold text-slate-900">{{ $item->name }}</h2>
                                <p class="mt-1 text-xs text-slate-500">{{ $item->category ?: $item->code }}</p>
                                @if ($item->description)
                                    <p class="mt-3 text-sm text-slate-600">{{ $item->description }}</p>
                                @endif
                            </div>
                            <span class="shrink-0 rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-bold text-emerald-700">{{ $item->available_quantity }} available</span>
                        </div>
                        <label class="mt-5 flex items-center justify-between gap-4 text-sm font-semibold text-slate-700">
                            <span>Quantity</span>
                            <input type="number" name="items[{{ $item->id }}]" value="{{ old('items.'.$item->id, 0) }}" min="0" max="{{ min(20, $item->available_quantity) }}" inputmode="numeric" class="w-24 rounded-lg border border-slate-300 px-3 py-2 text-right text-sm outline-none focus:border-orange-500 focus:ring-4 focus:ring-orange-100" aria-label="Quantity of {{ $item->name }}">
                        </label>
                    </article>
                @endforeach
            </div>
            <div class="sticky bottom-4 flex flex-col gap-3 rounded-2xl border border-orange-100 bg-white/95 p-4 shadow-lg backdrop-blur sm:flex-row sm:items-center sm:justify-between">
                <p class="text-sm text-slate-600">Your selection stays active for five minutes. Availability is checked again when you scan your ID.</p>
                <button type="submit" class="rounded-xl bg-orange-600 px-5 py-3 text-sm font-bold text-white transition hover:bg-orange-700">Confirm selection</button>
            </div>
        </form>
    @else
        <section class="rounded-2xl border border-slate-200 bg-white p-8 text-center shadow-sm">
            <h2 class="font-bold text-slate-900">No items are available right now</h2>
            <p class="mt-2 text-sm text-slate-600">Please check back later or ask the kiosk attendant for help.</p>
        </section>
    @endif
@endsection
