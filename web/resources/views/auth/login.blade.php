@extends('layouts.guest')

@section('title', 'Giriş yap')

@section('content')
    <h2 class="text-4xl font-semibold">Giriş yap</h2>
    <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Hesabınızla devam edin.</p>

    @if ($errors->any())
        <div class="alert-error mt-4" role="alert">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('login.attempt') }}" class="mt-6 space-y-4" x-data="{ loading: false }" @submit="loading = true">
        @csrf

        <div>
            <label for="email" class="label">E-posta</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="username" class="input">
        </div>

        <div>
            <label for="password" class="label">Parola</label>
            <input id="password" name="password" type="password" required autocomplete="current-password" class="input">
        </div>

        <button type="submit" class="btn btn-primary w-full" :disabled="loading">
            <span x-show="!loading">Giriş yap</span>
            <span x-show="loading" x-cloak>Giriş yapılıyor…</span>
        </button>
    </form>

    <div class="mt-6 flex items-center justify-between text-sm">
        <a href="{{ route('password.forgot') }}" class="link">Parolamı unuttum</a>
        <a href="{{ route('activate') }}" class="link">Hesabımı aktive et</a>
    </div>

    <p class="mt-5 border-t border-slate-200 pt-5 text-center text-sm text-slate-500 dark:border-slate-800 dark:text-slate-400">İşletmeniz henüz kayıtlı değil mi? <a href="{{ route('register') }}" class="link">İşletme hesabı oluşturun</a></p>
@endsection
