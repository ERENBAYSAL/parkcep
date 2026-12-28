<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · {{ config('app.name') }}</title>
    @include('partials.favicon')
    @include('partials.theme-init')
    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @endif
</head>
<body class="min-h-screen" style="background-color: var(--page, #eef0f2);">
    <main class="flex min-h-screen flex-col items-center justify-center px-6 py-12 text-center">
        {{-- İnik bariyer --}}
        <svg viewBox="0 0 360 150" class="mb-8 w-full max-w-sm" aria-hidden="true">
            <rect x="24" y="34" width="46" height="102" rx="6" fill="#0f56b3" />
            <path d="M39 84V56h9.500a8 8 0 0 1 0 16H39" fill="none" stroke="#fff" stroke-width="6" />
            <rect x="58" y="44" width="290" height="16" rx="3" fill="#ffc72c" />
            <path d="M112 44h26l-10 16h-26zM170 44h26l-10 16h-26zM228 44h26l-10 16h-26zM286 44h26l-10 16h-26z" fill="#1b1f24" />
            <path d="M0 139h360" stroke="currentColor" stroke-width="5" opacity=".35" />
        </svg>

        <h1 class="text-4xl font-semibold">@yield('title')</h1>
        <p class="mt-3 max-w-md leading-relaxed text-slate-600 dark:text-slate-300">@yield('message')</p>
        <p class="mt-2 text-sm text-slate-500 dark:text-slate-400">Hata kodu: @yield('code')</p>

        <div class="mt-8 flex flex-wrap justify-center gap-3">
            <a href="{{ url('/') }}" class="btn btn-primary">Ana sayfaya dön</a>
            <button type="button" class="btn btn-secondary" data-go-back>Geri git</button>
        </div>
    </main>
</body>
</html>
