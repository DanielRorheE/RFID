@extends('layouts.app')

@section('title', 'Borrowers')

@section('content')
    <div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <p class="text-sm text-slate-500">{{ $borrowers->total() }} registered borrowers.</p>
            <p class="mt-1 text-xs text-slate-400">Each borrower card UID maps to one person in the system.</p>
        </div>
        <a href="{{ route('borrowers.create') }}" class="inline-flex items-center gap-2 self-start rounded-lg bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-indigo-700">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="h-4 w-4"><path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14M5 12h14"/></svg>
            Register borrower
        </a>
    </div>

    <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <form method="GET" class="flex gap-3 border-b border-slate-100 p-4">
            <input type="text" name="search" value="{{ $search }}" placeholder="Search name, code, email or card UID…"
                   class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm outline-none focus:border-indigo-500 focus:ring-4 focus:ring-indigo-100">
            <button class="rounded-lg bg-slate-900 px-5 py-2.5 text-sm font-semibold text-white hover:bg-slate-800">Search</button>
        </form>

        <div class="overflow-x-auto">
            <table class="w-full min-w-[900px] text-left text-sm">
                <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wider text-slate-500">
                    <tr>
                        <th class="px-6 py-3">Borrower</th>
                        <th class="px-6 py-3">Card UID</th>
                        <th class="px-6 py-3">Department</th>
                        <th class="px-6 py-3">Type</th>
                        <th class="px-6 py-3">Access</th>
                        <th class="px-6 py-3">Active loans</th>
                        <th class="px-6 py-3 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($borrowers as $borrower)
                        <tr class="transition hover:bg-slate-50/70">
                            <td class="px-6 py-4">
                                <p class="font-semibold text-slate-800">{{ $borrower->name }}</p>
                                <p class="mt-0.5 text-xs text-slate-400">ID {{ $borrower->displayId() }} · {{ $borrower->code }} · {{ $borrower->email ?? 'no email' }}</p>
                            </td>
                            <td class="px-6 py-4"><code class="rounded bg-slate-100 px-2 py-1 font-mono text-xs text-slate-600">{{ $borrower->tag_uid ?? '—' }}</code></td>
                            <td class="px-6 py-4 text-slate-600">{{ $borrower->department ?? '—' }}</td>
                            <td class="px-6 py-4"><span class="rounded-full bg-indigo-50 px-2.5 py-1 text-xs font-bold text-indigo-700">{{ ucfirst($borrower->type) }}</span></td>
                            <td class="px-6 py-4">
                                <span class="rounded-full px-2.5 py-1 text-xs font-bold {{ $borrower->is_banned ? 'bg-rose-50 text-rose-700' : 'bg-emerald-50 text-emerald-700' }}">{{ $borrower->is_banned ? 'Banned' : 'Active' }}</span>
                            </td>
                            <td class="px-6 py-4">
                                <span class="font-semibold {{ $borrower->activeLoans()->count() > 0 ? 'text-amber-600' : 'text-slate-400' }}">{{ $borrower->activeLoans()->count() }}</span>
                            </td>
                            <td class="px-6 py-4">
                                <div class="flex justify-end gap-2">
                                    <form method="POST" action="{{ route('borrowers.ban', $borrower) }}">
                                        @csrf
                                        <input type="hidden" name="is_banned" value="{{ $borrower->is_banned ? 0 : 1 }}">
                                        <button class="rounded-lg border px-3 py-1.5 text-xs font-semibold {{ $borrower->is_banned ? 'border-emerald-200 text-emerald-700 hover:bg-emerald-50' : 'border-rose-200 text-rose-700 hover:bg-rose-50' }}">{{ $borrower->is_banned ? 'Unban' : 'Ban' }}</button>
                                    </form>
                                    <a href="{{ route('borrowers.edit', $borrower) }}" class="rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-semibold text-slate-600 hover:text-indigo-600">Edit</a>
                                    <form method="POST" action="{{ route('borrowers.destroy', $borrower) }}" onsubmit="return confirm('Remove this borrower?')">
                                        @csrf @method('DELETE')
                                        <button class="rounded-lg border border-rose-100 px-3 py-1.5 text-xs font-semibold text-rose-600 hover:bg-rose-50">Delete</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-6 py-14 text-center text-sm text-slate-400">No borrowers found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-slate-100 px-6 py-4">{{ $borrowers->links() }}</div>
    </div>
@endsection
