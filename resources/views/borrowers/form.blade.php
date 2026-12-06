@extends('layouts.app')

@section('title', $borrower->exists ? 'Edit borrower' : 'Register borrower')

@section('content')
    <div class="mx-auto max-w-3xl">
        <a href="{{ route('borrowers.index') }}" class="mb-5 inline-flex items-center gap-2 text-sm font-medium text-slate-500 hover:text-indigo-600">← Back to borrowers</a>

        <form method="POST" action="{{ $borrower->exists ? route('borrowers.update', $borrower) : route('borrowers.store') }}" class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
            @csrf
            @if ($borrower->exists) @method('PUT') @endif

            <h2 class="text-lg font-bold text-slate-900">{{ $borrower->exists ? 'Update borrower' : 'Register a new borrower' }}</h2>
            <p class="mt-1 text-sm text-slate-500">Assign an RFID card UID so the kiosk can identify them instantly.</p>

            <div class="mt-8 grid gap-5 sm:grid-cols-2">
                <div>
                    <label for="name" class="mb-1.5 block text-sm font-semibold text-slate-700">Full name *</label>
                    <input id="name" name="name" value="{{ old('name', $borrower->name) }}" required class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm outline-none focus:border-indigo-500 focus:ring-4 focus:ring-indigo-100">
                </div>
                <div>
                    <label for="code" class="mb-1.5 block text-sm font-semibold text-slate-700">Borrower code <span class="font-normal text-slate-400">(auto if blank)</span></label>
                    <input id="code" name="code" value="{{ old('code', $borrower->code) }}" placeholder="BRW-0005" class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm outline-none focus:border-indigo-500 focus:ring-4 focus:ring-indigo-100">
                </div>
                <div>
                    <label for="email" class="mb-1.5 block text-sm font-semibold text-slate-700">Email</label>
                    <input id="email" name="email" type="email" value="{{ old('email', $borrower->email) }}" class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm outline-none focus:border-indigo-500 focus:ring-4 focus:ring-indigo-100">
                </div>
                <div>
                    <label for="department" class="mb-1.5 block text-sm font-semibold text-slate-700">Department</label>
                    <input id="department" name="department" value="{{ old('department', $borrower->department) }}" class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm outline-none focus:border-indigo-500 focus:ring-4 focus:ring-indigo-100">
                </div>
                <div>
                    <label for="tag_uid" class="mb-1.5 block text-sm font-semibold text-slate-700">RFID card UID</label>
                    <input id="tag_uid" name="tag_uid" value="{{ old('tag_uid', $borrower->tag_uid) }}" placeholder="B1000000000005" class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 font-mono text-sm uppercase outline-none focus:border-indigo-500 focus:ring-4 focus:ring-indigo-100">
                    <p class="mt-1.5 text-xs text-slate-400">Tap the card on the kiosk and copy the UID from RFID Activity.</p>
                </div>
                <div>
                    <label for="phone" class="mb-1.5 block text-sm font-semibold text-slate-700">Phone</label>
                    <input id="phone" name="phone" value="{{ old('phone', $borrower->phone) }}" class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm outline-none focus:border-indigo-500 focus:ring-4 focus:ring-indigo-100">
                </div>
                <div>
                    <label for="type" class="mb-1.5 block text-sm font-semibold text-slate-700">Type</label>
                    <select id="type" name="type" class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm outline-none focus:border-indigo-500 focus:ring-4 focus:ring-indigo-100">
                        @foreach (['student', 'staff', 'guest'] as $option)
                            <option value="{{ $option }}" @selected(old('type', $borrower->type ?? 'student') === $option)>{{ ucfirst($option) }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="mt-8 flex gap-3 border-t border-slate-100 pt-6">
                <button type="submit" class="rounded-lg bg-indigo-600 px-5 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-indigo-700">{{ $borrower->exists ? 'Save changes' : 'Register borrower' }}</button>
                <a href="{{ route('borrowers.index') }}" class="rounded-lg border border-slate-300 px-5 py-2.5 text-sm font-semibold text-slate-600 hover:bg-slate-50">Cancel</a>
            </div>
        </form>
    </div>
@endsection
