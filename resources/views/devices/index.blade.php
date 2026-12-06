@extends('layouts.app')

@section('title', 'Reader Control')

@section('content')
    <div class="mb-6">
        <p class="text-sm text-slate-500">Connect a reader, choose a mode, and scan. Previously approved USB readers reconnect automatically.</p>
    </div>

    @if ($devices->contains(fn ($device) => ! $device->is_active))
        <div class="mb-5 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
            <span><strong>Reader disabled.</strong> Enable it to accept scans.</span>
            @foreach ($devices->where('is_active', false) as $disabledDevice)
                <form method="POST" action="{{ route('devices.toggle', $disabledDevice) }}">
                    @csrf
                    <button class="rounded-lg bg-rose-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-rose-700">Enable {{ $disabledDevice->code }}</button>
                </form>
            @endforeach
        </div>
    @endif

    <div class="grid gap-5 xl:grid-cols-[minmax(0,1.4fr)_minmax(320px,0.8fr)]">
        <div class="space-y-5">
            @forelse ($devices as $device)
                <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-4">
                        <div>
                            <div class="flex items-center gap-2">
                                <span class="h-2.5 w-2.5 rounded-full {{ $device->isOnline() && $device->is_active ? 'bg-emerald-500' : 'bg-slate-300' }}"></span>
                                <h2 class="font-bold text-slate-900">{{ $device->name }}</h2>
                                <span class="font-mono text-xs text-slate-400">{{ $device->code }}</span>
                            </div>
                            <p class="mt-1 text-xs text-slate-500">
                                {{ ! $device->is_active ? 'Disabled' : ($device->isOnline() ? 'Online · '.$device->last_seen_at?->diffForHumans() : 'Waiting for reader') }}
                            </p>
                        </div>
                        <form method="POST" action="{{ route('devices.toggle', $device) }}">
                            @csrf
                            <button class="rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold {{ $device->is_active ? 'text-slate-500 hover:bg-slate-50' : 'text-emerald-700 hover:bg-emerald-50' }}">
                                {{ $device->is_active ? 'Disable' : 'Enable' }}
                            </button>
                        </form>
                    </div>

                    <div class="p-5">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Reader mode</p>
                                <p class="mt-1 text-sm text-slate-600">
                                    {{ $device->mode === 'borrow' ? 'Scan borrower card, then item.' : 'Scan an item to return it.' }}
                                </p>
                            </div>
                            <div class="flex gap-2">
                                <form method="POST" action="{{ route('devices.mode', $device) }}">
                                    @csrf
                                    <input type="hidden" name="mode" value="borrow">
                                    <button class="rounded-lg px-3 py-2 text-xs font-semibold {{ $device->mode === 'borrow' ? 'bg-indigo-600 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}">Borrow</button>
                                </form>
                                <form method="POST" action="{{ route('devices.mode', $device) }}">
                                    @csrf
                                    <input type="hidden" name="mode" value="return">
                                    <button class="rounded-lg px-3 py-2 text-xs font-semibold {{ $device->mode === 'return' ? 'bg-indigo-600 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}">Return</button>
                                </form>
                            </div>
                        </div>

                        <div class="mt-4 flex items-center justify-between rounded-xl bg-slate-50 px-4 py-3 text-sm">
                            <span class="text-slate-500">Active borrower</span>
                            @if ($device->currentBorrower)
                                <span class="flex items-center gap-3">
                                    <strong class="text-slate-800">{{ $device->currentBorrower->name }}</strong>
                                    <form method="POST" action="{{ route('devices.clear', $device) }}">
                                        @csrf
                                        <button class="text-xs font-semibold text-rose-600 hover:underline">Clear</button>
                                    </form>
                                </span>
                            @else
                                <span class="text-slate-400">None</span>
                            @endif
                        </div>

                        <details class="mt-4 border-t border-slate-100 pt-4">
                            <summary class="cursor-pointer text-xs font-semibold text-slate-500 hover:text-slate-800">Manual test and recent scans</summary>
                            <form class="mt-3 flex gap-2 simulate-form" data-device="{{ $device->id }}">
                                @csrf
                                <input type="text" name="uid" required placeholder="Enter a tag UID" aria-label="Tag UID"
                                       class="min-w-0 flex-1 rounded-lg border border-slate-300 px-3 py-2 font-mono text-xs uppercase outline-none focus:border-indigo-500 focus:ring-4 focus:ring-indigo-100">
                                <button class="rounded-lg bg-slate-900 px-4 py-2 text-xs font-semibold text-white hover:bg-slate-800">Test scan</button>
                            </form>
                            <div class="mt-2 hidden rounded-lg px-3 py-2 text-xs font-medium simulate-result"></div>
                            <div class="mt-4 space-y-2">
                                @forelse ($device->scans->take(5) as $scan)
                                    <div class="flex items-center justify-between gap-3 rounded-lg bg-slate-50 px-3 py-2 text-xs">
                                        <span class="min-w-0 truncate">
                                            <code class="font-mono text-slate-600">{{ $scan->uid }}</code>
                                            <span class="ml-2 text-slate-500">{{ $scan->message }}</span>
                                        </span>
                                        <span class="shrink-0 text-slate-400">{{ $scan->created_at?->diffForHumans() }}</span>
                                    </div>
                                @empty
                                    <p class="text-xs text-slate-400">No scans yet.</p>
                                @endforelse
                            </div>
                        </details>
                    </div>
                </section>
            @empty
                <section class="rounded-2xl border border-slate-200 bg-white p-8 text-center shadow-sm">
                    <h2 class="font-semibold text-slate-800">No reader registered</h2>
                    <p class="mt-1 text-sm text-slate-500">Run the database seeder to create the demo reader.</p>
                </section>
            @endforelse
        </div>

        @if ($devices->isNotEmpty())
        <section id="usb-serial-panel"
                 data-scan-url="{{ $devices->first() ? route('devices.simulate', $devices->first()) : '' }}"
                 class="h-fit rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h2 class="font-bold text-slate-900">USB reader</h2>
                    <p class="mt-1 text-xs text-slate-500">Plug in your reader, then scan a registered tag.</p>
                </div>
                <span data-usb-status class="shrink-0 rounded-full bg-slate-100 px-3 py-1 text-xs font-bold text-slate-600">Waiting</span>
            </div>

            <div data-usb-serial-unsupported class="mt-3 hidden rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800">
                Serial connection requires Chrome or Edge. Keyboard readers still work.
            </div>
            <div data-usb-hid-unsupported class="mt-2 hidden rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800">
                HID connection requires Chrome or Edge.
            </div>

            <div class="mt-4 grid grid-cols-2 gap-2">
                <button type="button" data-usb-connect class="rounded-lg bg-indigo-600 px-3 py-2.5 text-sm font-semibold text-white hover:bg-indigo-700">Connect serial</button>
                <button type="button" data-usb-hid-connect class="rounded-lg border border-slate-200 px-3 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Connect HID</button>
            </div>

            <div class="mt-3 flex items-center justify-between">
                <button type="button" data-usb-disconnect class="text-xs font-semibold text-slate-500 hover:text-slate-800">Disconnect reader</button>
                <span class="text-xs text-slate-400">One-time browser permission</span>
            </div>

            <details class="mt-4 border-t border-slate-100 pt-4">
                <summary class="cursor-pointer text-xs font-semibold text-slate-500 hover:text-slate-800">Advanced serial settings</summary>
                <div class="mt-3 flex items-center gap-3">
                    <label class="text-xs font-semibold text-slate-500" for="usb-baud">Baud rate</label>
                    <select id="usb-baud" data-usb-baud class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700">
                        <option value="9600">9600</option>
                        <option value="19200">19200</option>
                        <option value="38400">38400</option>
                        <option value="57600">57600</option>
                        <option value="115200" selected>115200</option>
                    </select>
                </div>
                <div data-usb-log class="mt-3 h-32 overflow-y-auto rounded-lg bg-slate-950 p-3 text-[11px] leading-5"></div>
                <form data-usb-send-form class="mt-2 flex gap-2">
                    <input type="text" data-usb-command placeholder="Serial command"
                           class="min-w-0 flex-1 rounded-lg border border-slate-300 px-3 py-2 font-mono text-xs outline-none focus:border-indigo-500 focus:ring-4 focus:ring-indigo-100">
                    <button type="submit" class="rounded-lg bg-slate-900 px-3 py-2 text-xs font-semibold text-white hover:bg-slate-800">Send</button>
                </form>
            </details>
        </section>
        @endif
    </div>
@endsection

@push('scripts')
<script>
document.querySelectorAll('.simulate-form').forEach((form) => {
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const deviceId = form.dataset.device;
        const result = form.parentElement.querySelector('.simulate-result');
        const uid = form.querySelector('input[name="uid"]').value.trim();
        const token = document.querySelector('meta[name="csrf-token"]').content;

        result.classList.remove('hidden');
        result.textContent = 'Processing scan…';
        result.className = 'mt-2 rounded-lg bg-slate-100 px-3 py-2 text-xs font-medium text-slate-600 simulate-result';

        try {
            const response = await fetch('/devices/' + deviceId + '/simulate', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token, 'Accept': 'application/json' },
                body: JSON.stringify({ uid })
            });
            const data = await response.json();
            if (!response.ok) throw new Error(data.message || 'Scan could not be processed.');
            const success = data.ok === true;
            result.className = 'mt-2 rounded-lg px-3 py-2 text-xs font-medium simulate-result ' +
                (success ? 'bg-emerald-50 text-emerald-800' : 'bg-rose-50 text-rose-800');
            result.textContent = data.title + ' — ' + data.message;
            if (success) setTimeout(() => window.location.reload(), 1200);
        } catch (error) {
            result.className = 'mt-2 rounded-lg bg-rose-50 px-3 py-2 text-xs font-medium text-rose-800 simulate-result';
            result.textContent = error.message;
        }
    });
});
</script>
@endpush
