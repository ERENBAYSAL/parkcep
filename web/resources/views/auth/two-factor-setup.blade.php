@extends('layouts.guest')

@section('title', 'İki aşamalı doğrulamayı kur')

@section('content')
    <div x-data="twoFactorSetup(@js($uri), @js($secret))">
        <h2 class="text-4xl font-semibold">İki aşamalı doğrulamayı kurun</h2>
        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Yönetici hesapları için zorunludur. Telefonunuzda bir authenticator uygulaması (Google Authenticator, Microsoft Authenticator, Authy vb.) gerekir.</p>

        @if ($errors->any())
            <div class="alert-error mt-4" role="alert">{{ $errors->first() }}</div>
        @endif

        <ol class="mt-5 list-decimal space-y-1 pl-5 text-sm text-slate-700 dark:text-slate-300">
            <li>Authenticator uygulamasında yeni hesap ekleyin.</li>
            <li>Aşağıdaki QR kodu tarayın.</li>
            <li>Uygulamanın gösterdiği 6 haneli kodu girin.</li>
        </ol>

        <div class="mt-5 flex justify-center">
            <div class="rounded-lg bg-white p-2 ring-1 ring-slate-200">
                <img x-show="qr" :src="qr" alt="Authenticator için QR kod" class="h-56 w-56">
                <div x-show="!qr" class="flex h-56 w-56 items-center justify-center text-sm text-slate-500">QR kod hazırlanıyor…</div>
            </div>
        </div>

        <p class="mt-3 text-center text-xs text-slate-500 dark:text-slate-400">QR kodu tarayamıyorsanız bu anahtarı uygulamaya elle girin:</p>
        <p class="mt-1 text-center"><code class="select-all rounded bg-slate-100 px-2 py-1 font-mono text-sm dark:bg-slate-800" x-text="grouped"></code></p>

        <form method="POST" action="{{ route('two-factor.setup.confirm') }}" class="mt-6 space-y-4">
            @csrf

            <div>
                <label for="code" class="label">Doğrulama kodu</label>
                <input id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required class="input text-center text-lg tracking-widest" placeholder="000000">
            </div>

            <button type="submit" class="btn btn-primary w-full">Etkinleştir ve giriş yap</button>
        </form>

        <form method="POST" action="{{ route('two-factor.cancel') }}" class="mt-4 text-center">
            @csrf
            <button type="submit" class="text-sm text-slate-500 hover:text-slate-700 dark:text-slate-400 dark:hover:text-slate-200">Vazgeç ve giriş sayfasına dön</button>
        </form>
    </div>
@endsection
