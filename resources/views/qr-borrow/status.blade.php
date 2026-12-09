@extends('layouts.public')

@section('title', 'Confirm your checkout')

@section('content')
    <section class="mx-auto max-w-2xl rounded-3xl border border-slate-200 bg-white p-6 shadow-sm sm:p-9">
        <p class="text-xs font-bold uppercase tracking-[0.2em] text-orange-800">Borrowing kiosk</p>
        <h1 class="mt-2 text-3xl font-bold tracking-tight text-slate-900">Your selection is confirmed</h1>
        <p data-qr-request-message class="mt-4 rounded-xl bg-orange-50 p-4 text-sm leading-6 text-orange-950" role="status">
            Please scan your registered borrower ID at the RFID reader to complete your checkout.
        </p>

        <h2 class="mt-7 text-sm font-bold uppercase tracking-wide text-slate-500">Selected items</h2>
        <ul class="mt-3 divide-y divide-slate-100 rounded-xl border border-slate-200">
            @foreach ($items as $item)
                <li class="flex items-center justify-between gap-4 px-4 py-3 text-sm">
                    <span class="font-semibold text-slate-800">{{ $item['name'] }}</span>
                    <span class="text-slate-600">× {{ $item['quantity'] }}</span>
                </li>
            @endforeach
        </ul>

        <p data-qr-request-borrower class="mt-4 hidden text-sm font-semibold text-emerald-700"></p>
        <p data-qr-request-error class="mt-4 hidden text-sm font-semibold text-rose-700"></p>
        <div class="mt-8 flex flex-wrap gap-3">
            <a href="{{ route('qr-borrow.index') }}" data-qr-request-return class="rounded-lg border border-slate-200 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Choose different items</a>
            <a href="{{ route('qr-borrow.index') }}" data-qr-request-again class="hidden rounded-lg bg-orange-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-orange-700">Start another checkout</a>
        </div>
    </section>

    <script>
        (() => {
            const statusUrl = @json(route('qr-borrow.status', $checkout->token));
            const message = document.querySelector('[data-qr-request-message]');
            const borrower = document.querySelector('[data-qr-request-borrower]');
            const error = document.querySelector('[data-qr-request-error]');
            const returnLink = document.querySelector('[data-qr-request-return]');
            const againLink = document.querySelector('[data-qr-request-again]');
            let finished = false;

            async function refreshStatus() {
                if (finished) return;
                try {
                    const response = await fetch(statusUrl, { headers: { 'Accept': 'application/json' } });
                    if (!response.ok) throw new Error('Could not check checkout status.');
                    const data = await response.json();

                    if (data.status === 'completed') {
                        message.textContent = 'Checkout complete. Your items are recorded as borrowed and are due in two days.';
                        borrower.textContent = `Borrower: ${data.borrower || 'registered card'}`;
                        borrower.classList.remove('hidden');
                        returnLink.classList.add('hidden');
                        againLink.classList.remove('hidden');
                        finished = true;
                    } else if (data.status === 'expired') {
                        message.textContent = 'This selection expired before an ID was scanned.';
                        returnLink.textContent = 'Select items again';
                        finished = true;
                    } else if (data.status === 'failed') {
                        message.textContent = data.message || 'The selected items could not be checked out.';
                        returnLink.textContent = 'Select items again';
                        finished = true;
                    }
                } catch (requestError) {
                    error.textContent = requestError.message;
                    error.classList.remove('hidden');
                }
            }

            refreshStatus();
            window.setInterval(refreshStatus, 2000);
        })();
    </script>
@endsection
