@extends('layouts.app')

@section('title', 'RFID Activity')

@section('content')
    <div class="mb-6">
        <p class="text-sm text-slate-500">Every tag read from the ESP32 kiosk, including accepted and rejected scans.</p>
        <p class="mt-1 text-xs text-slate-400">Use the UID column to register new item tags or borrower cards.</p>
    </div>

    <div class="mb-4 flex flex-wrap gap-2">
        @foreach (['' => 'All reads', 'success' => 'Accepted', 'rejected' => 'Rejected'] as $key => $label)
            <a href="{{ route('activity.index', $key !== '' ? ['result' => $key] : []) }}" class="rounded-full px-4 py-2 text-sm font-semibold transition {{ $result === $key ? 'bg-slate-900 text-white' : 'bg-white text-slate-600 border border-slate-200 hover:bg-slate-50' }}">{{ $label }}</a>
        @endforeach
    </div>

    <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[760px] text-left text-sm">
                <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wider text-slate-500">
                    <tr>
                        <th class="px-6 py-3">Time</th>
                        <th class="px-6 py-3">UID</th>
                        <th class="px-6 py-3">Tag type</th>
                        <th class="px-6 py-3">Action</th>
                        <th class="px-6 py-3">Message</th>
                        <th class="px-6 py-3">Kiosk</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($events as $event)
                        <tr class="transition hover:bg-slate-50/70">
                            <td class="whitespace-nowrap px-6 py-4 text-slate-500">{{ $event->created_at?->format('M d, Y H:i:s') }}</td>
                            <td class="px-6 py-4"><code class="rounded bg-slate-100 px-2 py-1 font-mono text-xs text-slate-700">{{ $event->uid ?? '—' }}</code></td>
                            <td class="px-6 py-4">
                                <span class="rounded-full px-2.5 py-1 text-xs font-bold {{ $event->kind === 'borrower' ? 'bg-indigo-50 text-indigo-700' : ($event->kind === 'item' ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-600') }}">{{ ucfirst($event->kind) }}</span>
                            </td>
                            <td class="px-6 py-4 text-slate-600">{{ ucfirst($event->action) }}</td>
                            <td class="px-6 py-4">
                                <div class="flex items-center gap-2">
                                    <span class="h-2 w-2 shrink-0 rounded-full {{ $event->success ? 'bg-emerald-500' : 'bg-rose-500' }}"></span>
                                    <span class="{{ $event->success ? 'text-slate-700' : 'text-rose-600' }}">{{ $event->message }}</span>
                                </div>
                            </td>
                            <td class="px-6 py-4 text-slate-500">{{ $event->device?->code ?? 'MANUAL' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-6 py-14 text-center text-sm text-slate-400">No RFID reads recorded yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-slate-100 px-6 py-4">{{ $events->links() }}</div>
    </div>
@endsection
