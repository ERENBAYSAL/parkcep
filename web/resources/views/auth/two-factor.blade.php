@extends('layouts.guest')

@section('title', 'İki aşamalı doğrulama')

@section('content')
    <h2 class="text-4xl font-semibold">İki aşamalı doğrulama</h2>
    <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Authenticator uygulamanızdaki 6 haneli kodu girin.</p>

    @if ($errors->any())
        <div class="alert-error mt-4" role="alert">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('two-factor.verify') }}" class="mt-6 space-y-4" x-data="{ recovery: false }">
        @csrf

        <div x-show="!recovery">
            <label for="code" class="label">Doğrulama kodu</label>
            <input id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="7" autofocus :disabled="recovery" class="input text-center text-lg tracking-widest" placeholder="000000">
        </div>

        <div x-show="recovery" x-cloak>
            <label for="recovery_code" class="label">Kurtarma kodu</label>
            <input id="recovery_code" name="recovery_code" type="text" autocomplete="off" :disabled="!recovery" class="input text-center font-mono" placeholder="abcde-fghij">
            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Her kurtarma kodu yalnızca bir kez kullanılabilir.</p>
        </div>

        <button type="submit" class="btn btn-primary w-full">Doğrula</button>

        <button type="button" class="link block w-full text-center text-sm" @click="recovery = !recovery" x-text="recovery ? 'Doğrulama kodu kullan' : 'Kurtarma kodu kullan'"></button>
    </form>

    <form method="POST" action="{{ route('two-factor.cancel') }}" class="mt-4 text-center">
        @csrf
        <button type="submit" class="text-sm text-slate-500 hover:text-slate-700 dark:text-slate-400 dark:hover:text-slate-200">Giriş sayfasına dön</button>
    </form>
@endsection
