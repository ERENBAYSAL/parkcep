@extends('layouts.guest')

@section('title', 'E-posta doğrulama')

@section('content')
    <div x-data="verifyEmail(@js(request()->query('email', '')), @js(request()->query('token', '')))" x-init="run()">
        <h2 class="text-4xl font-semibold">E-posta doğrulama</h2>

        <div x-show="state === 'loading'" class="mt-4 text-sm text-slate-500 dark:text-slate-400">Doğrulanıyor…</div>

        <div x-show="state === 'ok'" x-cloak>
            <div class="alert-success mt-4" x-text="message"></div>
            <p class="mt-4 text-sm text-slate-600 dark:text-slate-300">Mobil uygulamaya dönebilir veya web üzerinden devam edebilirsiniz.</p>
            <a href="{{ route('login') }}" class="btn btn-primary mt-4 w-full">Giriş yap</a>
        </div>

        <div x-show="state === 'fail'" x-cloak>
            <div class="alert-error mt-4" role="alert" x-text="message"></div>
            <p class="mt-4 text-sm text-slate-600 dark:text-slate-300">Giriş yaptıktan sonra yeni bir doğrulama e-postası isteyebilirsiniz.</p>
            <a href="{{ route('login') }}" class="btn btn-secondary mt-4 w-full">Giriş yap</a>
        </div>
    </div>
@endsection
