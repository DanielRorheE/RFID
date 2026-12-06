<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sign in · {{ config('app.name') }}</title>
    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @else
        <link rel="stylesheet" href="{{ asset('css/fallback.css') }}">
    @endif
</head>
<body class="min-h-screen bg-slate-950">
    <div class="flex min-h-screen">
        <div class="hidden w-1/2 flex-col justify-between bg-gradient-to-br from-indigo-700 via-indigo-900 to-slate-950 p-14 text-white lg:flex">
            <div class="flex items-center gap-3">
                <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-white/15 backdrop-blur">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-6 w-6"><path stroke-linecap="round" stroke-linejoin="round" d="M7 7h10v10H7zM4 4h4v4H4zm12 0h4v4h-4zM4 16h4v4H4zm12 0h4v4h-4z"/></svg>
                </div>
                <div>
                    <p class="font-bold">RFID Manager</p>
                    <p class="text-sm text-indigo-200">Smart Borrowing System</p>
                </div>
            </div>

            <div class="max-w-lg">
                <h2 class="text-4xl font-bold leading-tight tracking-tight">Asset checkout that just works.</h2>
                <p class="mt-5 text-indigo-200">Tap a borrower card, tap the item, and the kiosk handles the rest — instant OLED confirmation, LED feedback, and a live dashboard.</p>
                <div class="mt-10 grid grid-cols-3 gap-4">
                    @foreach ([['MFRC522', '13.56 MHz reader'], ['ESP32', 'WiFi kiosk'], ['Live API', 'Instant sync']] as $feature)
                        <div class="rounded-xl border border-white/10 bg-white/5 p-4">
                            <p class="text-sm font-semibold">{{ $feature[0] }}</p>
                            <p class="mt-1 text-xs text-indigo-200">{{ $feature[1] }}</p>
                        </div>
                    @endforeach
                </div>
            </div>

            <p class="text-xs text-indigo-300">Secure kiosk console · Authorized staff only</p>
        </div>

        <div class="flex flex-1 items-center justify-center px-6 py-12">
            <div class="w-full max-w-md">
                <div class="mb-8 lg:hidden">
                    <div class="mb-4 flex h-12 w-12 items-center justify-center rounded-xl bg-indigo-600 text-white">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-7 w-7"><path stroke-linecap="round" stroke-linejoin="round" d="M7 7h10v10H7zM4 4h4v4H4zm12 0h4v4h-4zM4 16h4v4H4zm12 0h4v4h-4z"/></svg>
                    </div>
                    <h1 class="text-2xl font-bold text-slate-900">RFID Manager</h1>
                </div>

                <h1 class="text-3xl font-bold tracking-tight text-slate-900">Welcome back</h1>
                <p class="mt-2 text-sm text-slate-500">Sign in to manage your smart borrowing system.</p>

                @if (session('success'))
                    <div class="mt-6 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('success') }}</div>
                @endif

                <form method="POST" action="{{ route('login') }}" class="mt-8 space-y-5">
                    @csrf
                    <div>
                        <label for="email" class="mb-1.5 block text-sm font-semibold text-slate-700">Email address</label>
                        <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="username"
                               class="w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm outline-none transition focus:border-indigo-500 focus:ring-4 focus:ring-indigo-100 @error('email') border-rose-400 @enderror"
                               placeholder="admin@rfid.local">
                        @error('email')<p class="mt-1.5 text-xs text-rose-600">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="password" class="mb-1.5 block text-sm font-semibold text-slate-700">Password</label>
                        <input id="password" name="password" type="password" required autocomplete="current-password"
                               class="w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm outline-none transition focus:border-indigo-500 focus:ring-4 focus:ring-indigo-100"
                               placeholder="••••••••">
                    </div>
                    <label class="flex items-center gap-2 text-sm text-slate-600">
                        <input type="checkbox" name="remember" class="h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                        Remember me
                    </label>
                    <button type="submit" class="w-full rounded-xl bg-indigo-600 px-4 py-3 text-sm font-semibold text-white shadow-lg shadow-indigo-600/20 transition hover:bg-indigo-700 focus:outline-none focus:ring-4 focus:ring-indigo-200">
                        Sign in to dashboard
                    </button>
                </form>

                <div class="mt-8 rounded-xl border border-slate-200 bg-slate-50 p-4 text-xs leading-relaxed text-slate-500">
                    <p class="font-semibold text-slate-700">Demo access</p>
                    <p class="mt-1">Email <code class="rounded bg-white px-1 py-0.5 font-mono text-slate-700">admin@rfid.local</code> · Password <code class="rounded bg-white px-1 py-0.5 font-mono text-slate-700">password</code></p>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
