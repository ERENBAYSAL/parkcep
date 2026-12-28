<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Giriş') · {{ config('app.name') }}</title>
    @include('partials.favicon')
    @include('partials.theme-init')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen">
    <a href="#icerik" class="skip-link">Forma geç</a>
    <div class="auth-grid">
        {{-- Sol: otopark fotoğrafı (yalnızca geniş ekranda). --}}
        <section class="auth-hero">
            <img src="{{ asset('images/login-photo.jpg') }}" alt="" class="auth-scene">

            <div class="auth-brand">
                <span><x-brand class="h-14 w-14" /></span>
                <span class="font-display text-2xl font-semibold">{{ config('app.name') }} Paneli</span>
            </div>

            <div class="auth-copy">
                <p class="font-display text-5xl font-bold leading-none text-balance xl:text-6xl">Otopark işletmeleri için kurumsal yönetim platformu</p>
                <p class="mt-5 max-w-xl text-lg leading-snug">Doluluk, giriş-çıkış, rezervasyon, abonelik ve tahsilat süreçlerinizi tek merkezden, güvenle yönetin.</p>
            </div>
        </section>

        {{-- Sağ: form --}}
        <main id="icerik" tabindex="-1" class="auth-main outline-none">
            <div class="absolute right-4 top-4">
                @include('partials.theme-switcher')
            </div>

            <div class="mb-6 flex items-center gap-3 lg:hidden">
                <x-brand class="h-11 w-11" />
                <span class="font-display text-2xl font-semibold">{{ config('app.name') }} Paneli</span>
            </div>

            <div class="auth-card @yield('cardClass')">
                @yield('content')
            </div>

            <p class="mt-6 text-xs text-slate-400 lg:hidden">© {{ date('Y') }} {{ config('app.name') }}</p>
            <p class="mt-6 text-center text-xs text-slate-500 dark:text-slate-400"><a href="{{ route('legal.privacy') }}" class="link" data-privacy-open>Gizlilik ve KVKK Aydınlatma Metni</a></p>
        </main>
    </div>
    <x-privacy-dialog />
</body>
</html>
