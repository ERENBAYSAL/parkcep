@extends('layouts.guest')

@section('title', 'Parolamı unuttum')

@section('content')
    <div x-data="forgotForm()">
        <h2 class="text-4xl font-semibold">Parolamı unuttum</h2>
        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">E-posta adresinize bir parola sıfırlama bağlantısı gönderelim.</p>

        <div x-show="done" x-cloak class="alert-success mt-4" x-text="message"></div>

        <form x-show="!done" @submit.prevent="submit()" class="mt-6 space-y-4">
            <div x-show="error" x-cloak class="alert-error" role="alert" x-text="error"></div>

            <div>
                <label for="email" class="label">E-posta</label>
                <input id="email" type="email" x-model="form.email" required autofocus autocomplete="username" class="input" :class="err('email') && 'input-error'">
                <p class="field-error" x-show="err('email')" x-text="err('email')"></p>
            </div>

            <button type="submit" class="btn btn-primary w-full" :disabled="loading" x-text="loading ? 'Gönderiliyor…' : 'Bağlantı gönder'"></button>
        </form>

        <p class="mt-6 text-center text-sm"><a href="{{ route('login') }}" class="link">Giriş sayfasına dön</a></p>
    </div>
@endsection
