@extends('layouts.guest')

@section('title', 'Hesabı aktive et')

@section('content')
    <div x-data="activateForm(@js(request()->query('email', '')))">
        <h2 class="text-4xl font-semibold">Hesabınızı aktive edin</h2>
        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Size verilen aktivasyon koduyla kendi parolanızı belirleyin.</p>

        <div x-show="done" x-cloak>
            <div class="alert-success mt-4" x-text="message"></div>
            <a href="{{ route('login') }}" class="btn btn-primary mt-4 w-full">Giriş yap</a>
        </div>

        <form x-show="!done" @submit.prevent="submit()" class="mt-6 space-y-4">
            <div x-show="error" x-cloak class="alert-error" role="alert" x-text="error"></div>

            <div>
                <label for="email" class="label">E-posta</label>
                <input id="email" type="email" x-model="form.email" required autocomplete="username" class="input" :class="err('email') && 'input-error'">
                <p class="field-error" x-show="err('email')" x-text="err('email')"></p>
            </div>

            <div>
                <label for="token" class="label">Aktivasyon kodu</label>
                <input id="token" type="text" x-model="form.token" required autocomplete="off" class="input font-mono" :class="err('token') && 'input-error'">
                <p class="field-error" x-show="err('token')" x-text="err('token')"></p>
            </div>

            <div>
                <label for="password" class="label">Yeni parola</label>
                <input id="password" type="password" x-model="form.password" required autocomplete="new-password" class="input" :class="err('password') && 'input-error'">
                <p class="field-error" x-show="err('password')" x-text="err('password')"></p>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">En az 10 karakter; büyük harf, küçük harf ve rakam içermelidir.</p>
            </div>

            <div>
                <label for="password_confirmation" class="label">Parola (tekrar)</label>
                <input id="password_confirmation" type="password" x-model="form.password_confirmation" required autocomplete="new-password" class="input">
            </div>

            <button type="submit" class="btn btn-primary w-full" :disabled="loading" x-text="loading ? 'Aktive ediliyor…' : 'Hesabı aktive et'"></button>
        </form>

        <p class="mt-6 text-center text-sm"><a href="{{ route('login') }}" class="link">Giriş sayfasına dön</a></p>
    </div>
@endsection
