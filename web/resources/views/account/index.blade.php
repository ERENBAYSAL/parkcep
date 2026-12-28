@extends('layouts.app')

@section('title', 'Hesabım')
@section('heading', 'Hesabım')

@section('content')
    @php($user = auth()->user())

    <div x-data="accountPage(@js($user->hasTwoFactorEnabled()))" class="mx-auto grid max-w-5xl gap-4 lg:grid-cols-2">
        {{-- Hesap bilgisi --}}
        <section class="card p-5">
            <h2 class="font-semibold">Hesap bilgileri</h2>
            <dl class="mt-4 space-y-3 text-sm">
                <div class="flex justify-between gap-4"><dt class="text-slate-500 dark:text-slate-400">Ad</dt><dd class="font-medium">{{ $user->name }}</dd></div>
                <div class="flex justify-between gap-4"><dt class="text-slate-500 dark:text-slate-400">E-posta</dt><dd class="font-medium">{{ $user->email }}</dd></div>
                <div class="flex justify-between gap-4"><dt class="text-slate-500 dark:text-slate-400">Ünvan</dt><dd class="font-medium">{{ $user->role->label() }}</dd></div>
                @if ($user->business)
                    <div class="flex justify-between gap-4"><dt class="text-slate-500 dark:text-slate-400">İşletme</dt><dd class="font-medium">{{ $user->business->name }}</dd></div>
                @endif
                <div class="flex items-center justify-between gap-4">
                    <dt class="text-slate-500 dark:text-slate-400">İki aşamalı doğrulama</dt>
                    <dd>
                        @if ($user->hasTwoFactorEnabled())
                            <span class="badge badge-green">Etkin</span>
                        @elseif ($user->requiresTwoFactor())
                            <span class="badge badge-red">Kurulmamış</span>
                        @else
                            <span class="badge badge-gray">Zorunlu değil</span>
                        @endif
                    </dd>
                </div>
            </dl>
        </section>

        @include('account.partials.profile')

        {{-- Parola değiştir --}}
        <section class="card p-5">
            <h2 class="font-semibold">Parolayı değiştir</h2>
            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Parolayı değiştirdiğinizde bu oturum dışındaki tüm oturumlarınız (diğer tarayıcılar ve mobil cihazlar) kapanır.</p>

            <form @submit.prevent="changePassword()" class="mt-4 space-y-4">
                <div x-show="pwError" x-cloak class="alert-error" role="alert" x-text="pwError"></div>
                <div x-show="pwOk" x-cloak class="alert-success" x-text="pwOk"></div>

                <div>
                    <label for="a-current" class="label">Mevcut parola</label>
                    <input id="a-current" type="password" x-model="pw.current_password" required autocomplete="current-password" class="input" :class="pwErr('current_password') && 'input-error'">
                    <p class="field-error" x-show="pwErr('current_password')" x-text="pwErr('current_password')"></p>
                </div>

                <div>
                    <label for="a-new" class="label">Yeni parola</label>
                    <input id="a-new" type="password" x-model="pw.password" required autocomplete="new-password" class="input" :class="pwErr('password') && 'input-error'">
                    <p class="field-error" x-show="pwErr('password')" x-text="pwErr('password')"></p>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">En az 10 karakter; büyük harf, küçük harf ve rakam içermelidir.</p>
                </div>

                <div>
                    <label for="a-confirm" class="label">Yeni parola (tekrar)</label>
                    <input id="a-confirm" type="password" x-model="pw.password_confirmation" required autocomplete="new-password" class="input">
                </div>

                <div class="flex justify-end">
                    <button type="submit" class="btn btn-primary" :disabled="pwBusy" x-text="pwBusy ? 'Kaydediliyor…' : 'Parolayı değiştir'"></button>
                </div>
            </form>
        </section>

        @include('account.partials.sessions')

        @include('account.partials.notifications')

        {{-- Kurtarma kodları --}}
        <section class="card p-5 lg:col-span-2">
            <h2 class="font-semibold">Kurtarma kodları</h2>

            @if ($user->hasTwoFactorEnabled())
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Telefonunuza erişemediğinizde giriş yapmak için kullanılır. Yeni kodlar ürettiğinizde eski kodların hepsi geçersiz olur.</p>

                <form @submit.prevent="regenerate()" class="mt-4 grid items-end gap-4 sm:grid-cols-3">
                    <div x-show="rcError" x-cloak class="alert-error sm:col-span-3" role="alert" x-text="rcError"></div>

                    <div>
                        <label for="a-rc-pass" class="label">Parolanız</label>
                        <input id="a-rc-pass" type="password" x-model="rc.password" required autocomplete="current-password" class="input" :class="rcErr('password') && 'input-error'">
                        <p class="field-error" x-show="rcErr('password')" x-text="rcErr('password')"></p>
                    </div>

                    <div>
                        <label for="a-rc-code" class="label">Doğrulama kodu</label>
                        <input id="a-rc-code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="7" x-model="rc.code" required placeholder="000000" class="input text-center tracking-widest" :class="rcErr('code') && 'input-error'">
                        <p class="field-error" x-show="rcErr('code')" x-text="rcErr('code')"></p>
                    </div>

                    <button type="submit" class="btn btn-secondary" :disabled="rcBusy" x-text="rcBusy ? 'Üretiliyor…' : 'Yeni kodlar üret'"></button>
                </form>

                <div x-show="codes" x-cloak class="mt-5">
                    <div class="alert-warning">Bu kodları bir daha göremezsiniz. Güvenli bir yere kaydedin; her kod yalnızca bir kez kullanılabilir.</div>

                    <ul class="mt-4 grid grid-cols-2 gap-2 sm:grid-cols-4">
                        <template x-for="c in codes" :key="c">
                            <li class="rounded-lg bg-slate-100 px-3 py-2 text-center font-mono text-sm dark:bg-slate-800" x-text="c"></li>
                        </template>
                    </ul>

                    <div class="mt-4 flex gap-2">
                        <button type="button" class="btn btn-secondary" @click="copy()" x-text="copied ? 'Kopyalandı' : 'Kopyala'"></button>
                        <button type="button" class="btn btn-secondary" @click="download()">İndir (.txt)</button>
                    </div>
                </div>
            @else
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Bu hesapta iki aşamalı doğrulama etkin değil. Platform ve işletme yöneticileri için zorunludur, personel ve müşteriler için ilk sürümde zorunlu tutulmaz.</p>
            @endif
        </section>

        @include('account.partials.delete')
    </div>
@endsection
