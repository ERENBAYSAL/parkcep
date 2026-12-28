<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Gizlilik ve KVKK Aydınlatma Metni · {{ config('app.name') }}</title>
    @include('partials.favicon')
    @include('partials.theme-init')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-50 text-slate-800 antialiased dark:bg-slate-950 dark:text-slate-200">
    <header class="border-b border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
        <div class="mx-auto flex max-w-3xl items-center justify-between px-4 py-3">
            <a href="{{ url('/') }}" class="flex items-center gap-2.5 font-semibold"><x-brand class="h-8 w-8" /> {{ config('app.name') }}</a>
            <a href="{{ url('/') }}" class="link text-sm">← Geri dön</a>
        </div>
    </header>

    <main class="mx-auto max-w-3xl px-4 py-8">
        @if (app()->environment('local'))
            <div class="alert-warning mb-6">Geliştirme ortamı uyarısı: Bu bir şablon metindir. Canlıya çıkmadan önce hukuk danışmanınızla gözden geçirin ve <code>.env</code> içindeki <code>LEGAL_*</code> değerlerini doldurun. (Bu kutu canlıda görünmez.)</div>
        @endif

        <h1 class="text-2xl font-semibold">Gizlilik ve KVKK Aydınlatma Metni</h1>
        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Son güncelleme: {{ config('legal.updated_at') }}</p>

        <div class="card mt-6 space-y-8 p-6 leading-relaxed">
            @include('legal.partials.privacy-text')
        </div>
    </main>
</body>
</html>
