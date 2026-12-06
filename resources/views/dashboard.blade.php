@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')
    <div class="mb-8 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <p class="text-sm text-slate-500">A quick view of your inventory and current loans.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('loans.create') }}" class="inline-flex items-center gap-2 rounded-lg bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-indigo-700">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="h-4 w-4"><path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14M5 12h14"/></svg>
                New checkout
            </a>
            <a href="{{ route('devices.index') }}" class="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm transition hover:bg-slate-50">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-4 w-4"><path stroke-linecap="round" stroke-linejoin="round" d="M9 3v2m6-2v2M9 19v2m6-2v2M5 9H3m2 6H3m18-6h-2m2 6h-2M7 19h10a2 2 0 002-2V7a2 2 0 00-2-2H7a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
                Reader control
            </a>
        </div>
    </div>

    {{-- Stat cards --}}
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @php
            $cards = [
                ['key' => 'total_items', 'label' => 'Total assets', 'hint' => 'Registered RFID-tagged items', 'color' => 'indigo', 'icon' => 'M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4'],
                ['key' => 'available_items', 'label' => 'Available', 'hint' => 'Ready to borrow', 'color' => 'emerald', 'icon' => 'M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z'],
                ['key' => 'borrowed_items', 'label' => 'Checked out', 'hint' => 'Currently with borrowers', 'color' => 'amber', 'icon' => 'M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z'],
                ['key' => 'overdue_loans', 'label' => 'Overdue', 'hint' => 'Past due date', 'color' => 'rose', 'icon' => 'M12 9v2m0 4h.01m-6.9 7h13.8a2 2 0 001.7-3l-6.9-12a2 2 0 00-3.4 0L3.4 20a2 2 0 001.7 3z'],
            ];
        @endphp
        @foreach ($cards as $card)
            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm transition hover:shadow-md">
                <div class="flex items-start justify-between">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">{{ $card['label'] }}</p>
                        <p class="mt-3 text-3xl font-bold tracking-tight text-slate-900" data-stat="{{ $card['key'] }}">{{ $stats[$card['key']] }}</p>
                        <p class="mt-2 text-xs text-slate-400">{{ $card['hint'] }}</p>
                    </div>
                    <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-{{ $card['color'] }}-50 text-{{ $card['color'] }}-600">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-5 w-5"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $card['icon'] }}"/></svg>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="mt-6 grid gap-6 xl:grid-cols-3">
        {{-- Activity feed --}}
        <section class="xl:col-span-2 rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="flex items-center justify-between border-b border-slate-100 px-6 py-4">
                <div>
                    <h2 class="text-base font-bold text-slate-900">Live RFID activity</h2>
                    <p class="mt-0.5 text-xs text-slate-500">Latest checkouts, returns, and tag scans</p>
                </div>
                <a href="{{ route('activity.index') }}" class="text-xs font-semibold text-indigo-600 hover:text-indigo-800">View all →</a>
            </div>
            <ul id="live-activity" class="divide-y divide-slate-100">
                @forelse ($activity as $row)
                    <li class="flex items-start gap-3 px-6 py-4">
                        <span class="mt-1.5 h-2.5 w-2.5 shrink-0 rounded-full
                            {{ $row['tone'] === 'success' ? 'bg-emerald-500' : ($row['tone'] === 'error' ? 'bg-rose-500' : ($row['tone'] === 'info' ? 'bg-indigo-500' : 'bg-slate-300')) }}"></span>
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-semibold text-slate-800">{{ $row['title'] }}</p>
                            <p class="truncate text-xs text-slate-500">{{ $row['subtitle'] }}</p>
                        </div>
                        <span class="shrink-0 text-xs text-slate-400">{{ $row['time']?->diffForHumans() }}</span>
                    </li>
                @empty
                    <li class="px-6 py-10 text-center text-sm text-slate-400">No activity yet. Tap a card at the kiosk to begin.</li>
                @endforelse
            </ul>
        </section>

        {{-- Kiosk panel --}}
        <section class="rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-100 px-6 py-4">
                <h2 class="text-base font-bold text-slate-900">Readers</h2>
                <p class="mt-0.5 text-xs text-slate-500">Reader status and active mode</p>
            </div>
            <div class="divide-y divide-slate-100">
                @forelse ($devices as $device)
                    <div class="px-6 py-5">
                        <div class="flex items-center justify-between">
                            <div class="flex items-center gap-2">
                                <span class="h-2.5 w-2.5 rounded-full {{ $device->isOnline() && $device->is_active ? 'bg-emerald-500' : 'bg-slate-300' }}"></span>
                                <p class="text-sm font-semibold text-slate-800">{{ $device->name }}</p>
                            </div>
                            <span class="rounded-full px-2.5 py-1 text-xs font-bold {{ $device->mode === 'borrow' ? 'bg-indigo-50 text-indigo-700' : 'bg-amber-50 text-amber-700' }}">
                                {{ strtoupper($device->mode) }}
                            </span>
                        </div>
                        <p class="mt-2 text-xs text-slate-500">
                            {{ $device->isOnline() ? 'Online · last seen '.$device->last_seen_at?->diffForHumans() : 'Offline · awaiting heartbeat' }}
                        </p>
                        <div class="mt-3 rounded-lg bg-slate-50 px-3 py-2 text-xs text-slate-600">
                            @if ($device->currentBorrower)
                                Active card: <span class="font-semibold text-slate-800">{{ $device->currentBorrower->name }}</span>
                            @else
                                No borrower card scanned
                            @endif
                        </div>
                    </div>
                @empty
                    <p class="px-6 py-8 text-center text-sm text-slate-400">No kiosk registered. Run the database seeder.</p>
                @endforelse
            </div>
            <div class="border-t border-slate-100 px-6 py-4">
                <a href="{{ route('devices.index') }}" class="block rounded-lg bg-slate-900 px-4 py-2.5 text-center text-sm font-semibold text-white transition hover:bg-slate-800">Open kiosk control</a>
            </div>
        </section>
    </div>

@endsection

@push('scripts')
<script>
(function () {
    const endpoint = @json(route('dashboard.live'));
    const activityList = document.getElementById('live-activity');

    function toneClass(tone) {
        if (tone === 'success') return 'bg-emerald-500';
        if (tone === 'error') return 'bg-rose-500';
        if (tone === 'info') return 'bg-indigo-500';
        return 'bg-slate-300';
    }

    async function refresh() {
        try {
            const response = await fetch(endpoint, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
            if (!response.ok) return;
            const data = await response.json();

            Object.entries(data.stats || {}).forEach(([key, value]) => {
                document.querySelectorAll('[data-stat="' + key + '"]').forEach((el) => { el.textContent = value; });
            });
            const bar = document.querySelector('[data-bar="utilization"]');
            if (bar) bar.style.width = (data.stats.utilization || 0) + '%';

            if (activityList && Array.isArray(data.activity)) {
                activityList.innerHTML = '';
                if (data.activity.length === 0) {
                    const li = document.createElement('li');
                    li.className = 'px-6 py-10 text-center text-sm text-slate-400';
                    li.textContent = 'No activity yet. Tap a card at the kiosk to begin.';
                    activityList.appendChild(li);
                }
                data.activity.forEach((row) => {
                    const li = document.createElement('li');
                    li.className = 'flex items-start gap-3 px-6 py-4';
                    const dot = document.createElement('span');
                    dot.className = 'mt-1.5 h-2.5 w-2.5 shrink-0 rounded-full ' + toneClass(row.tone);
                    const body = document.createElement('div');
                    body.className = 'min-w-0 flex-1';
                    const title = document.createElement('p');
                    title.className = 'truncate text-sm font-semibold text-slate-800';
                    title.textContent = row.title;
                    const subtitle = document.createElement('p');
                    subtitle.className = 'truncate text-xs text-slate-500';
                    subtitle.textContent = row.subtitle;
                    body.append(title, subtitle);
                    const time = document.createElement('span');
                    time.className = 'shrink-0 text-xs text-slate-400';
                    time.textContent = row.time;
                    li.append(dot, body, time);
                    activityList.appendChild(li);
                });
            }
        } catch (error) {
            // Keep last known values when the network is unavailable.
        }
    }

    setInterval(refresh, 5000);
    setInterval(() => {
        const clock = document.getElementById('live-clock');
        if (clock) clock.textContent = new Date().toLocaleString();
    }, 30000);
})();
</script>
@endpush
