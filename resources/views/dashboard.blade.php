@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')
    @php
        $qrBorrowUrl = rtrim((string) config('app.url'), '/').route('qr-borrow.index', [], false);
    @endphp
    <div id="scan-toasts" class="fixed right-4 top-20 z-50 space-y-2" aria-live="assertive"></div>

    <div class="mx-auto max-w-7xl space-y-6">
        <header data-dashboard-hero class="relative overflow-hidden rounded-3xl bg-gradient-to-br from-orange-50 via-amber-50 to-[#fff7ed] p-6 text-slate-900 shadow-sm sm:p-8">
            <div class="absolute -right-12 -top-20 h-64 w-64 rounded-full border-[36px] border-orange-200/50"></div>
            <div class="relative flex flex-col gap-5 sm:flex-row sm:items-end sm:justify-between">
                <div class="max-w-2xl">
                    <p class="text-xs font-bold uppercase tracking-[0.2em] text-orange-800">RFID borrowing · inventory</p>
                    <h2 class="mt-3 text-3xl font-bold tracking-tight sm:text-4xl">Your borrowing dashboard</h2>
                    <p class="mt-3 max-w-xl text-sm leading-6 text-slate-600 sm:text-base">Borrow an item, manage stock, and see the latest checkouts in one place.</p>
                </div>
                <div class="flex flex-wrap gap-3">
                    <a href="{{ route('items.create') }}" class="inline-flex items-center gap-2 rounded-xl bg-white px-4 py-3 text-sm font-bold text-orange-800 shadow-sm transition hover:bg-orange-50">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="h-4 w-4"><path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14m-7-7h14"/></svg>
                        Add item
                    </a>
                    <a href="{{ route('items.index') }}" class="inline-flex items-center gap-2 rounded-xl border border-white/40 px-4 py-3 text-sm font-semibold text-white transition hover:bg-white/10">Manage inventory</a>
                </div>
            </div>
        </header>

        <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4" aria-label="Borrowing summary">
            <article class="rounded-2xl border border-orange-100 bg-white p-5 shadow-sm">
                <div class="flex items-center justify-between">
                    <p class="text-sm font-semibold text-slate-500">Inventory types</p>
                    <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-orange-50 text-orange-700">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-5 w-5"><path stroke-linecap="round" stroke-linejoin="round" d="M4 7.5 12 3l8 4.5v9L12 21l-8-4.5v-9ZM4.5 7.8 12 12l7.5-4.2M12 12v9"/></svg>
                    </span>
                </div>
                <p class="mt-4 text-3xl font-bold tracking-tight text-slate-900">{{ $inventoryItems->count() }}</p>
                <p class="mt-1 text-xs text-slate-500">Registered item records</p>
            </article>
            <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <div class="flex items-center justify-between">
                    <p class="text-sm font-semibold text-slate-500">Units available</p>
                    <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-emerald-50 text-emerald-700">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-5 w-5"><path stroke-linecap="round" stroke-linejoin="round" d="m5 12 4 4L19 6"/></svg>
                    </span>
                </div>
                <p class="mt-4 text-3xl font-bold tracking-tight text-slate-900">{{ $availableUnits }}</p>
                <p class="mt-1 text-xs text-slate-500">Out of {{ $totalUnits }} total units</p>
            </article>
            <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <div class="flex items-center justify-between">
                    <p class="text-sm font-semibold text-slate-500">Borrowed today</p>
                    <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-amber-50 text-amber-700">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-5 w-5"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3M4 11h16M5 5h14a1 1 0 0 1 1 1v13H4V6a1 1 0 0 1 1-1Z"/></svg>
                    </span>
                </div>
                <p class="mt-4 text-3xl font-bold tracking-tight text-slate-900" data-today-borrows>{{ $todayBorrows }}</p>
                <p class="mt-1 text-xs text-slate-500">New checkouts today</p>
            </article>
            <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <div class="flex items-center justify-between">
                    <p class="text-sm font-semibold text-slate-500">Active loans</p>
                    <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-slate-100 text-slate-700">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-5 w-5"><path stroke-linecap="round" stroke-linejoin="round" d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/></svg>
                    </span>
                </div>
                <p class="mt-4 text-3xl font-bold tracking-tight text-slate-900" data-active-loans>{{ $activeLoans }}</p>
                <p class="mt-1 text-xs text-slate-500">Items currently checked out</p>
            </article>
        </section>

        <section class="flex flex-col gap-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:flex-row sm:items-center">
            <div class="flex h-56 w-56 shrink-0 items-center justify-center rounded-xl border border-slate-200 bg-white p-3" data-qr-code data-qr-value="{{ $qrBorrowUrl }}">
                <canvas aria-label="QR code for public item selection">QR code for item selection</canvas>
            </div>
            <div class="max-w-2xl">
                <p class="text-xs font-bold uppercase tracking-[0.18em] text-orange-800">Self-service checkout</p>
                <h2 class="mt-2 text-xl font-bold text-slate-900">Scan to choose items</h2>
                <p class="mt-2 text-sm leading-6 text-slate-600">Borrowers can scan this code, choose one or more available items, confirm, then scan their registered ID at the RFID reader. Checkout requests expire after five minutes.</p>
                <p data-qr-status class="mt-2 text-xs text-slate-500" role="status">QR code links to:</p>
                <a href="{{ $qrBorrowUrl }}" class="mt-1 inline-block break-all font-mono text-xs text-orange-800 underline" target="_blank" rel="noopener">{{ $qrBorrowUrl }}</a>
                <p class="mt-2 text-xs text-slate-500">For hosted use, set <code class="rounded bg-slate-100 px-1">APP_URL</code> to the public HTTPS address before displaying this QR code.</p>
            </div>
        </section>

        <div class="grid items-start gap-6 xl:grid-cols-[minmax(0,1.45fr)_minmax(19rem,0.8fr)]">
            <div class="space-y-6">
                <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                    <div class="flex flex-col gap-3 border-b border-slate-100 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h2 class="text-base font-bold text-slate-900">Items in the system</h2>
                            <p class="mt-1 text-xs text-slate-500">Manage stock, check availability, or remove an item.</p>
                        </div>
                        <a href="{{ route('items.create') }}" class="inline-flex items-center justify-center gap-2 self-start rounded-lg bg-orange-600 px-3.5 py-2 text-xs font-bold text-white transition hover:bg-orange-700 sm:self-auto">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="h-4 w-4"><path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14m-7-7h14"/></svg>
                            Add item
                        </a>
                    </div>
                    @if ($inventoryItems->isNotEmpty())
                        <div class="max-h-[34rem] overflow-auto">
                            <table class="w-full min-w-[690px] text-left text-sm">
                                <thead class="sticky top-0 z-10 bg-[#faf8f5] text-[11px] font-bold uppercase tracking-wider text-slate-500">
                                    <tr>
                                        <th class="px-5 py-3">Item</th>
                                        <th class="px-5 py-3">Stock</th>
                                        <th class="px-5 py-3">Tracking</th>
                                        <th class="px-5 py-3">Status</th>
                                        <th class="px-5 py-3 text-right">Actions</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    @foreach ($inventoryItems as $item)
                                        @php
                                            $availableQuantity = $item->status === 'available'
                                                ? max(0, (int) $item->quantity - (int) $item->damaged_quantity - (int) $item->active_loans_count)
                                                : 0;
                                            $statusClass = match ($item->status) {
                                                'available' => 'bg-emerald-50 text-emerald-700',
                                                'borrowed' => 'bg-orange-50 text-orange-800',
                                                'maintenance' => 'bg-slate-100 text-slate-600',
                                                'lost' => 'bg-rose-50 text-rose-700',
                                                default => 'bg-slate-100 text-slate-600',
                                            };
                                        @endphp
                                        <tr class="transition hover:bg-orange-50/40">
                                            <td class="px-5 py-4">
                                                <p class="font-semibold text-slate-900">{{ $item->name }}</p>
                                                <p class="mt-0.5 text-xs text-slate-400">{{ $item->code }}</p>
                                            </td>
                                            <td class="px-5 py-4">
                                                <p class="font-semibold text-slate-700">{{ $availableQuantity }} <span class="font-normal text-slate-400">/ {{ $item->quantity }}</span></p>
                                                <p class="mt-0.5 text-xs text-slate-400">available</p>
                                            </td>
                                            <td class="px-5 py-4">
                                                <span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $item->uid ? 'bg-slate-100 text-slate-600' : 'bg-orange-50 text-orange-800' }}">{{ $item->uid ? 'RFID tag' : 'Borrower card' }}</span>
                                            </td>
                                            <td class="px-5 py-4">
                                                <span class="rounded-full px-2.5 py-1 text-xs font-bold {{ $statusClass }}">{{ ucfirst($item->status) }}</span>
                                            </td>
                                            <td class="px-5 py-4">
                                                <div class="flex justify-end gap-2">
                                                    <a href="{{ route('items.edit', $item) }}" class="rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-semibold text-slate-600 transition hover:border-orange-200 hover:bg-orange-50 hover:text-orange-800">Edit</a>
                                                    <form method="POST" action="{{ route('items.destroy', $item) }}" onsubmit="return confirm('Remove this item from inventory? This cannot be undone.')">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" aria-label="Remove {{ $item->name }}" class="rounded-lg border border-rose-100 px-3 py-1.5 text-xs font-semibold text-rose-600 transition hover:bg-rose-50">Remove</button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @else
                        <div class="px-5 py-14 text-center">
                            <p class="text-sm font-semibold text-slate-700">No inventory items yet</p>
                            <p class="mt-1 text-xs text-slate-500">Add your first item to start tracking stock and loans.</p>
                            <a href="{{ route('items.create') }}" class="mt-4 inline-flex rounded-lg bg-orange-600 px-4 py-2 text-sm font-semibold text-white hover:bg-orange-700">Add your first item</a>
                        </div>
                    @endif
                </section>

                <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                    <div class="flex flex-col gap-3 border-b border-slate-100 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h2 class="text-base font-bold text-slate-900">Borrowers &amp; access</h2>
                            <p class="mt-1 text-xs text-slate-500">{{ $borrowerCount }} registered · {{ $bannedBorrowerCount }} banned. Banned borrowers cannot check out new items but can return existing loans.</p>
                        </div>
                        <a href="{{ route('borrowers.index') }}" class="self-start rounded-lg border border-slate-200 px-3.5 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-50 sm:self-auto">Manage all borrowers</a>
                    </div>
                    @if ($borrowers->isNotEmpty())
                        <div class="max-h-[28rem] overflow-auto">
                            <table class="w-full min-w-[740px] text-left text-sm">
                                <thead class="sticky top-0 z-10 bg-[#faf8f5] text-[11px] font-bold uppercase tracking-wider text-slate-500">
                                    <tr>
                                        <th class="px-5 py-3">Borrower</th>
                                        <th class="px-5 py-3">Card UID</th>
                                        <th class="px-5 py-3">Active loans</th>
                                        <th class="px-5 py-3">Access</th>
                                        <th class="px-5 py-3 text-right">Actions</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    @foreach ($borrowers as $borrower)
                                        <tr data-borrower-id="{{ $borrower->id }}" class="transition hover:bg-orange-50/40">
                                            <td class="px-5 py-4">
                                                <p class="font-semibold text-slate-900">{{ $borrower->name }}</p>
                                                <p class="mt-0.5 text-xs text-slate-400">ID {{ $borrower->displayId() }} · {{ $borrower->code }}</p>
                                            </td>
                                            <td class="px-5 py-4"><code class="font-mono text-xs text-slate-600">{{ $borrower->tag_uid ?? '—' }}</code></td>
                                            <td class="px-5 py-4 text-slate-600"><span data-borrower-active-loans>{{ $borrower->active_loans_count }}</span></td>
                                            <td class="px-5 py-4">
                                                <span class="rounded-full px-2.5 py-1 text-xs font-bold {{ $borrower->is_banned ? 'bg-rose-50 text-rose-700' : 'bg-emerald-50 text-emerald-700' }}">{{ $borrower->is_banned ? 'Banned' : 'Active' }}</span>
                                            </td>
                                            <td class="px-5 py-4">
                                                <div class="flex justify-end gap-2">
                                                    <form method="POST" action="{{ route('borrowers.ban', $borrower) }}">
                                                        @csrf
                                                        <input type="hidden" name="is_banned" value="{{ $borrower->is_banned ? 0 : 1 }}">
                                                        <button class="rounded-lg border px-3 py-1.5 text-xs font-semibold {{ $borrower->is_banned ? 'border-emerald-200 text-emerald-700 hover:bg-emerald-50' : 'border-rose-200 text-rose-700 hover:bg-rose-50' }}">{{ $borrower->is_banned ? 'Unban' : 'Ban' }}</button>
                                                    </form>
                                                    <a href="{{ route('borrowers.edit', $borrower) }}" class="rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-semibold text-slate-600 hover:bg-slate-50">Edit</a>
                                                </div>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @else
                        <div class="px-5 py-10 text-center">
                            <p class="text-sm text-slate-500">No borrowers registered yet.</p>
                            <a href="{{ route('borrowers.create') }}" class="mt-3 inline-flex rounded-lg bg-orange-600 px-4 py-2 text-xs font-semibold text-white hover:bg-orange-700">Register borrower</a>
                        </div>
                    @endif
                </section>

                <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                    <div class="border-b border-slate-100 px-5 py-4">
                        <h2 class="text-base font-bold text-slate-900">Recent borrowing records</h2>
                        <p class="mt-1 text-xs text-slate-500">The latest checkouts and returns.</p>
                    </div>
                    <ul id="live-borrow-records" class="divide-y divide-slate-100">
                        @forelse ($recentBorrows as $record)
                            <li class="grid gap-3 px-5 py-4 sm:grid-cols-[1fr_auto] sm:items-center">
                                <div class="min-w-0">
                                    <p class="truncate text-sm font-semibold text-slate-900">{{ $record['item_name'] }}</p>
                                    <p class="mt-1 text-sm text-slate-700">{{ $record['borrower_name'] }}</p>
                                    <p class="mt-1 truncate text-xs text-slate-500">Borrower {{ $record['borrower_number'] }} · Card UID {{ $record['card_uid'] }}</p>
                                    <p class="mt-1 text-xs text-slate-500">Borrowed: {{ \Illuminate\Support\Carbon::parse($record['borrowed_at'])->format('M d, Y H:i') }} · Due: {{ \Illuminate\Support\Carbon::parse($record['due_at'])->format('M d, Y H:i') }}</p>
                                </div>
                                <div class="flex items-center justify-between gap-4 sm:justify-end">
                                    <span class="rounded-full bg-orange-50 px-3 py-1 text-xs font-bold text-orange-800">{{ $record['record_number'] }}</span>
                                    <div class="text-right">
                                        <p class="text-xs font-semibold {{ $record['status'] === 'active' ? 'text-emerald-700' : 'text-slate-500' }}">{{ $record['status'] === 'active' ? 'Borrowed' : 'Completed' }}</p>
                                        <p class="mt-1 text-xs text-slate-400">{{ $record['time'] }}</p>
                                    </div>
                                </div>
                            </li>
                        @empty
                            <li class="px-5 py-10 text-center text-sm text-slate-400">No borrowing records yet. Scan a borrower ID to check out tagless stock.</li>
                        @endforelse
                    </ul>
                </section>
            </div>

            <aside class="space-y-6">
                @if ($device)
                    @include('partials.usb-serial-panel', ['device' => $device])

                    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                        <div class="flex items-center gap-2 text-sm">
                            <span data-device-dot class="h-2.5 w-2.5 shrink-0 rounded-full {{ $device->isOnline() ? 'bg-emerald-500' : 'bg-slate-300' }}"></span>
                            <span data-device-status class="text-slate-600">{{ $device->isOnline() ? 'Dashboard connection is online.' : 'Waiting for the reader connection.' }}</span>
                        </div>
                        <div class="mt-4 rounded-xl bg-[#faf8f5] p-4">
                            <p class="text-xs font-bold uppercase tracking-wide text-slate-500">Current borrower</p>
                            <p data-current-borrower class="mt-1 text-sm font-bold text-slate-900">
                                @if ($currentBorrower)
                                    {{ $currentBorrower->displayId() }} · {{ $currentBorrower->name }} · Card UID {{ $currentBorrower->tag_uid }}
                                @else
                                    No borrower scanned yet.
                                @endif
                            </p>
                            <p data-scan-state class="mt-1 text-xs text-slate-500">
                                {{ $scanState === 'AWAITING_ITEM_SCAN' ? 'Borrower captured — card-only stock checks out automatically; tagged items still need their tag.' : 'Ready for a borrower ID scan.' }}
                            </p>
                        </div>
                    </section>
                @else
                    <section class="rounded-2xl border border-amber-200 bg-amber-50 p-5 text-sm text-amber-900">
                        No RFID reader is registered. Register a reader before using automatic borrowing.
                    </section>
                @endif

                <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                    <h2 class="text-sm font-semibold text-slate-800">Manual scan fallback</h2>
                    <p class="mt-1 text-xs leading-5 text-slate-500">If the RFID reader is unavailable, enter a real borrower or item UID here. This submits a manual transaction.</p>
                    <form method="POST" action="{{ route('dashboard.scan') }}" class="mt-4 flex flex-col gap-2">
                        @csrf
                        <label class="sr-only" for="uid">Borrower or item card UID</label>
                        <input id="uid" name="uid" required placeholder="Borrower or item card UID" class="w-full rounded-lg border border-slate-300 px-3 py-2 font-mono text-sm uppercase outline-none focus:border-orange-500 focus:ring-4 focus:ring-orange-100">
                        <button type="submit" class="rounded-lg bg-orange-600 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-orange-700">Submit manual scan</button>
                    </form>
                </section>

                <details class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                    <summary class="cursor-pointer text-sm font-semibold text-slate-800">Audio announcements</summary>
                    <p class="mt-2 text-xs leading-5 text-slate-500">Spoken prompts use a warm feminine voice when available. Uploaded clips override built-in speech.</p>
                    <div class="mt-4 flex flex-wrap gap-2">
                        <button type="button" data-enable-audio class="rounded-lg bg-orange-600 px-3 py-2 text-xs font-semibold text-white hover:bg-orange-700">Enable audio</button>
                        <button type="button" data-mute-audio aria-pressed="false" class="rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">Mute</button>
                    </div>
                    <p data-audio-status class="mt-2 text-xs text-slate-500" role="status">Audio is disabled until enabled in this browser.</p>

                    <div class="mt-4 space-y-3">
                        @foreach ($audioEvents as $eventKey => $label)
                            @php($announcement = $audioAnnouncements->get($eventKey))
                            <article class="rounded-xl border border-slate-200 p-4">
                                <h3 class="text-sm font-semibold text-slate-800">{{ $label }}</h3>
                                @if ($announcement)
                                    <p class="mt-2 truncate text-xs text-slate-600" title="{{ $announcement->original_name }}">{{ $announcement->original_name }}</p>
                                @else
                                    <p class="mt-2 text-xs text-slate-500">Built-in spoken prompt will be used when available.</p>
                                @endif
                                <div class="mt-2 flex gap-2">
                                    <button type="button" data-test-audio="{{ $eventKey }}" class="rounded-lg bg-slate-900 px-3 py-2 text-xs font-semibold text-white hover:bg-slate-800">Test announcement</button>
                                    @if ($announcement)
                                        <form method="POST" action="{{ route('audio-announcements.destroy', $eventKey) }}">
                                            @csrf
                                            @method('DELETE')
                                            <button class="rounded-lg border border-rose-200 px-3 py-2 text-xs font-semibold text-rose-700 hover:bg-rose-50">Remove</button>
                                        </form>
                                    @endif
                                </div>
                                <form method="POST" action="{{ route('audio-announcements.store', $eventKey) }}" enctype="multipart/form-data" class="mt-3 border-t border-slate-100 pt-3">
                                    @csrf
                                    <label class="block text-xs font-medium text-slate-600" for="audio-{{ $eventKey }}">Upload clip</label>
                                    <input id="audio-{{ $eventKey }}" name="audio" type="file" accept=".mp3,.wav,.ogg,audio/mpeg,audio/wav,audio/ogg" required class="mt-2 block w-full text-xs text-slate-600 file:mr-3 file:rounded-md file:border-0 file:bg-orange-50 file:px-3 file:py-2 file:text-xs file:font-semibold file:text-orange-800 hover:file:bg-orange-100">
                                    <p class="mt-1 text-xs text-slate-400">MP3, WAV, or OGG · up to 10 MB</p>
                                    <button class="mt-2 rounded-lg border border-orange-200 px-3 py-2 text-xs font-semibold text-orange-800 hover:bg-orange-50">Save clip</button>
                                </form>
                            </article>
                        @endforeach
                    </div>
                </details>
            </aside>
        </div>

        <section data-card-registration data-initial-uid="{{ $unknownUid ?? '' }}" class="hidden rounded-2xl border border-amber-300 bg-amber-50 p-5 shadow-sm" role="status">
            <h2 class="text-sm font-bold text-amber-950">New RFID card detected</h2>
            <p class="mt-1 text-sm text-amber-900">UID: <code data-registration-uid class="font-mono font-bold"></code></p>
            <p class="mt-1 text-xs text-amber-800">Choose whether this tag belongs to a borrower or an item. The UID will be prefilled and checked for duplicates.</p>
            <div class="mt-3 flex flex-wrap gap-2">
                <a data-register-borrower data-base-url="{{ route('borrowers.create') }}" href="{{ route('borrowers.create') }}" class="rounded-lg bg-orange-600 px-4 py-2 text-sm font-semibold text-white hover:bg-orange-700">Register borrower card</a>
                <a data-register-item data-base-url="{{ route('items.create') }}" href="{{ route('items.create') }}" class="rounded-lg border border-amber-400 bg-white px-4 py-2 text-sm font-semibold text-amber-950 hover:bg-amber-100">Register item tag</a>
            </div>
        </section>
    </div>
@endsection

@push('scripts')
<script>
(function () {
    const endpoint = @json(route('dashboard.live'));
    const audioUrls = @json($audioUrls);
    const spokenAnnouncements = {
        ON_USER_ID_SCANNED: 'Hello! Please tap your card to borrow.',
        ON_BORROW_SUCCESS: 'Borrow confirmed.',
        ON_RETURN_FIRST_SCAN: 'To return, please tap twice.',
        ON_RETURN_SUCCESS: 'Return confirmed. Salamat!',
    };
    const recordsList = document.getElementById('live-borrow-records');
    const deviceStatus = document.querySelector('[data-device-status]');
    const deviceDot = document.querySelector('[data-device-dot]');
    const currentBorrower = document.querySelector('[data-current-borrower]');
    const scanState = document.querySelector('[data-scan-state]');
    const todayBorrows = document.querySelector('[data-today-borrows]');
    const activeLoans = document.querySelector('[data-active-loans]');
    const borrowerRows = document.querySelectorAll('[data-borrower-id]');
    const toastContainer = document.getElementById('scan-toasts');
    const audioStatus = document.querySelector('[data-audio-status]');
    const enableAudioButton = document.querySelector('[data-enable-audio]');
    const muteAudioButton = document.querySelector('[data-mute-audio]');
    const registrationPanel = document.querySelector('[data-card-registration]');
    const registrationUid = registrationPanel?.querySelector('[data-registration-uid]');
    const registerBorrowerLink = registrationPanel?.querySelector('[data-register-borrower]');
    const registerItemLink = registrationPanel?.querySelector('[data-register-item]');
    let scanCursor = Number(@json($scanCursor));
    let audioEnabled = localStorage.getItem('rfid-audio-enabled') !== 'false';
    let audioMuted = localStorage.getItem('rfid-audio-muted') === 'true';
    let audioContext = null;
    let activeAudio = null;
    let finishActiveAudio = null;
    let audioQueue = Promise.resolve();
    let refreshing = false;

    function showCardRegistration(rawUid) {
        const uid = String(rawUid || '').replace(/[^A-Za-z0-9]/g, '').toUpperCase();
        if (!uid || !registrationPanel || !registrationUid || !registerBorrowerLink || !registerItemLink) return;

        registrationUid.textContent = uid;
        const borrowerUrl = new URL(registerBorrowerLink.dataset.baseUrl, window.location.href);
        borrowerUrl.searchParams.set('tag_uid', uid);
        registerBorrowerLink.href = borrowerUrl.toString();
        const itemUrl = new URL(registerItemLink.dataset.baseUrl, window.location.href);
        itemUrl.searchParams.set('uid', uid);
        registerItemLink.href = itemUrl.toString();
        registrationPanel.classList.remove('hidden');
    }

    window.addEventListener('rfid:register-card', (event) => showCardRegistration(event.detail?.uid));
    if (registrationPanel?.dataset.initialUid) showCardRegistration(registrationPanel.dataset.initialUid);

    function showToast(message, tone = 'info') {
        if (!toastContainer) return;
        const toast = document.createElement('div');
        toast.className = 'max-w-sm rounded-lg px-4 py-3 text-sm shadow-lg ' +
            (tone === 'error' ? 'bg-rose-700 text-white' : 'bg-slate-900 text-white');
        toast.textContent = message;
        toastContainer.appendChild(toast);
        window.setTimeout(() => toast.remove(), 6000);
    }

    function renderDeviceStatus(online) {
        if (!deviceStatus || !deviceDot) return;
        deviceStatus.textContent = online
            ? 'Dashboard connection is online.'
            : 'Waiting for the reader connection.';
        deviceStatus.className = online ? 'text-emerald-700' : 'text-slate-600';
        deviceDot.className = 'h-2.5 w-2.5 shrink-0 rounded-full ' + (online ? 'bg-emerald-500' : 'bg-slate-300');
    }

    function renderCurrentBorrower(station) {
        if (!currentBorrower || !scanState) return;
        const borrower = station.current_borrower;
        if (borrower) {
            currentBorrower.textContent = `${borrower.number} · ${borrower.name} · Card UID ${borrower.card_uid}`;
            scanState.textContent = 'Borrower captured — card-only stock checks out automatically; tagged items still need their tag.';
            return;
        }

        currentBorrower.textContent = 'No borrower scanned yet.';
        scanState.textContent = station.scan_state === 'AWAITING_ITEM_SCAN'
            ? 'Borrower captured — card-only stock checks out automatically; tagged items still need their tag.'
            : 'Ready for a borrower ID scan.';
    }

    function renderRecentBorrows(records) {
        if (!recordsList || !Array.isArray(records)) return;
        recordsList.innerHTML = '';
        if (records.length === 0) {
            const empty = document.createElement('li');
            empty.className = 'px-5 py-10 text-center text-sm text-slate-400';
            empty.textContent = 'No borrowing records yet. Scan a borrower ID to check out tagless stock.';
            recordsList.appendChild(empty);
            return;
        }

        records.forEach((record) => {
            const row = document.createElement('li');
            row.className = 'grid gap-3 px-5 py-4 sm:grid-cols-[1fr_auto] sm:items-center';
            const borrowerInfo = document.createElement('div');
            borrowerInfo.className = 'min-w-0';
            const item = document.createElement('p');
            item.className = 'truncate text-sm font-semibold text-slate-900';
            item.textContent = record.item_name;
            const name = document.createElement('p');
            name.className = 'mt-1 text-sm text-slate-700';
            name.textContent = record.borrower_name;
            const card = document.createElement('p');
            card.className = 'mt-1 truncate text-xs text-slate-500';
            card.textContent = `Borrower ${record.borrower_number} · Card UID ${record.card_uid}`;
            borrowerInfo.append(item, name, card);
            const dates = document.createElement('p');
            dates.className = 'mt-1 text-xs text-slate-500';
            const formatDateTime = (value) => {
                if (!value) return '—';
                const date = new Date(value);
                return Number.isNaN(date.getTime()) ? '—' : date.toLocaleString();
            };
            dates.textContent = `Borrowed: ${formatDateTime(record.borrowed_at)} · Due: ${formatDateTime(record.due_at)}`;
            borrowerInfo.appendChild(dates);

            const details = document.createElement('div');
            details.className = 'flex items-center justify-between gap-4 sm:justify-end';
            const recordNumber = document.createElement('span');
            recordNumber.className = 'rounded-full bg-orange-50 px-3 py-1 text-xs font-bold text-orange-800';
            recordNumber.textContent = record.record_number;
            const statusInfo = document.createElement('div');
            statusInfo.className = 'text-right';
            const status = document.createElement('p');
            status.className = 'text-xs font-semibold ' + (record.status === 'active' ? 'text-emerald-700' : 'text-slate-500');
            status.textContent = record.status === 'active' ? 'Borrowed' : 'Completed';
            const time = document.createElement('p');
            time.className = 'mt-1 text-xs text-slate-400';
            time.textContent = record.time || '';
            statusInfo.append(status, time);
            details.append(recordNumber, statusInfo);
            row.append(borrowerInfo, details);
            recordsList.appendChild(row);
        });
    }

    function renderBorrowerLoanCounts(borrowers) {
        if (!Array.isArray(borrowers)) return;
        const counts = new Map(borrowers.map((borrower) => [
            String(borrower.id),
            Number(borrower.active_loans_count) || 0,
        ]));

        borrowerRows.forEach((row) => {
            const count = counts.get(row.dataset.borrowerId);
            const countElement = row.querySelector('[data-borrower-active-loans]');
            if (count !== undefined && countElement) countElement.textContent = String(count);
        });
    }

    function updateAudioControls() {
        if (enableAudioButton) {
            enableAudioButton.textContent = audioEnabled ? 'Audio enabled' : 'Enable audio';
            enableAudioButton.classList.toggle('bg-emerald-600', audioEnabled);
            enableAudioButton.classList.toggle('bg-orange-600', !audioEnabled);
        }
        if (muteAudioButton) {
            muteAudioButton.textContent = audioMuted ? 'Unmute' : 'Mute';
            muteAudioButton.setAttribute('aria-pressed', String(audioMuted));
        }
        if (audioStatus) {
            audioStatus.textContent = audioMuted
                ? 'Announcements are muted in this browser.'
                : (audioEnabled ? 'Announcements are enabled in this browser.' : 'Audio is disabled until enabled in this browser.');
        }
    }

    async function resumeAudioContext() {
        const AudioContextClass = window.AudioContext || window.webkitAudioContext;
        if (AudioContextClass) {
            audioContext = audioContext || new AudioContextClass();
            if (audioContext.state === 'suspended') await audioContext.resume();
        }
    }

    async function playErrorTone() {
        await resumeAudioContext();
        if (!audioContext) return;
        const oscillator = audioContext.createOscillator();
        const gain = audioContext.createGain();
        oscillator.frequency.value = 880;
        gain.gain.setValueAtTime(0.16, audioContext.currentTime);
        gain.gain.exponentialRampToValueAtTime(0.001, audioContext.currentTime + 0.22);
        oscillator.connect(gain);
        gain.connect(audioContext.destination);
        oscillator.start();
        oscillator.stop(audioContext.currentTime + 0.22);
    }

    function speakAnnouncement(text) {
        if (!window.speechSynthesis || typeof window.SpeechSynthesisUtterance !== 'function') {
            throw new Error('Spoken announcements are not supported by this browser.');
        }

        const synthesis = window.speechSynthesis;
        const utterance = new window.SpeechSynthesisUtterance(text);
        const voices = synthesis.getVoices();
        const englishVoices = voices.filter((candidate) => candidate.lang.toLowerCase().startsWith('en'));
        const feminineVoice = englishVoices.find((candidate) =>
            /female|zira|samantha|ava|allison|karen|susan|victoria|aria|jenny|michelle|tessa|moira|joanna|serena|hazel|emily|salli|kendra|kimberly|jasmine|wavenet-f|neural-f/i.test(candidate.name)
        );
        const voice = feminineVoice
            || voices.find((candidate) => candidate.lang.toLowerCase().startsWith('en-ph'))
            || englishVoices[0];
        if (voice) utterance.voice = voice;
        utterance.lang = voice?.lang || 'en-PH';
        utterance.rate = 0.92;
        utterance.pitch = 1.08;

        return new Promise((resolve, reject) => {
            finishActiveAudio = () => {
                synthesis.cancel();
                resolve();
            };
            utterance.addEventListener('end', resolve, { once: true });
            utterance.addEventListener('error', (event) => {
                reject(new Error('The spoken announcement could not be played: ' + event.error));
            }, { once: true });
            synthesis.speak(utterance);
        });
    }

    function playAnnouncement(eventKey, force = false) {
        if (!eventKey) return;
        audioQueue = audioQueue.then(async () => {
            if (audioMuted || (!audioEnabled && !force)) return;
            const url = audioUrls[eventKey];
            if (!url) {
                const text = spokenAnnouncements[eventKey];
                if (text) await speakAnnouncement(text);
                else if (eventKey === 'ON_SCAN_ERROR') await playErrorTone();
                return;
            }

            const player = new Audio(url);
            activeAudio = player;
            await new Promise((resolve, reject) => {
                finishActiveAudio = resolve;
                player.addEventListener('ended', resolve, { once: true });
                player.addEventListener('error', () => reject(new Error('The audio clip could not be loaded.')), { once: true });
                player.play().catch(reject);
            });
            if (activeAudio === player) activeAudio = null;
            finishActiveAudio = null;
        }).catch((error) => {
            activeAudio = null;
            finishActiveAudio = null;
            if (!audioMuted) showToast('Audio playback failed: ' + error.message, 'error');
        });
    }

    enableAudioButton?.addEventListener('click', () => {
        audioEnabled = true;
        localStorage.setItem('rfid-audio-enabled', 'true');
        updateAudioControls();
        if (audioMuted) {
            showToast('Audio is enabled but muted. Click Unmute to hear announcements.', 'error');
            return;
        }
        showToast('Audio is enabled. Playing the borrowing guidelines.');
        playAnnouncement('ON_USER_ID_SCANNED', true);
    });

    muteAudioButton?.addEventListener('click', () => {
        audioMuted = !audioMuted;
        localStorage.setItem('rfid-audio-muted', String(audioMuted));
        if (audioMuted && activeAudio) {
            activeAudio.pause();
            activeAudio.currentTime = 0;
            activeAudio = null;
            finishActiveAudio?.();
            finishActiveAudio = null;
        } else if (audioMuted && window.speechSynthesis?.speaking) {
            finishActiveAudio?.();
            finishActiveAudio = null;
        }
        updateAudioControls();
    });

    document.querySelectorAll('[data-test-audio]').forEach((button) => {
        button.addEventListener('click', () => {
            if (audioMuted) {
                showToast('Unmute announcements before testing a clip.');
                return;
            }
            const eventKey = button.dataset.testAudio;
            playAnnouncement(eventKey, true);
        });
    });

    async function refreshLive() {
        if (refreshing) return;
        refreshing = true;
        try {
            const url = new URL(endpoint, window.location.href);
            url.searchParams.set('after_scan_id', String(scanCursor));
            const response = await fetch(url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
            if (!response.ok) throw new Error('Dashboard polling returned HTTP ' + response.status);
            const data = await response.json();

            if (todayBorrows) todayBorrows.textContent = String(data.today_borrows || 0);
            if (activeLoans) activeLoans.textContent = String(data.active_loans || 0);
            renderDeviceStatus(Boolean(data.station && data.station.online));
            if (data.station) renderCurrentBorrower(data.station);
            renderBorrowerLoanCounts(data.borrowers);
            renderRecentBorrows(data.recent_borrows || []);

            (data.scan_events || []).forEach((event) => {
                scanCursor = Math.max(scanCursor, Number(event.id) || 0);
                if (!event.success) showToast(event.message || 'Invalid RFID scan.', 'error');
                if (event.registration_required && event.uid) showCardRegistration(event.uid);
                if (event.audio_event === 'ON_RETURN_SUCCESS') {
                    playAnnouncement(event.audio_event);
                    playAnnouncement('ON_USER_ID_SCANNED');
                } else if (event.audio_event !== 'ON_USER_ID_SCANNED') {
                    playAnnouncement(event.audio_event);
                }
            });
            scanCursor = Math.max(scanCursor, Number(data.scan_cursor) || 0);
        } catch (error) {
            if (deviceStatus) deviceStatus.textContent = 'Dashboard updates unavailable: ' + error.message;
        } finally {
            refreshing = false;
        }
    }

    updateAudioControls();
    refreshLive();
    setInterval(refreshLive, 2500);
})();
</script>
@endpush
