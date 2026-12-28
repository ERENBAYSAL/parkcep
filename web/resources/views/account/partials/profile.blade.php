{{-- Profil bilgileri --}}
<section x-data="profileForm(@js(['name' => $user->name, 'email' => $user->email]))" class="card p-5">
    <h2 class="font-semibold">Profil bilgileri</h2>

    <form @submit.prevent="save()" class="mt-4 space-y-4">
        <div x-show="ok" x-cloak class="alert-success" x-text="ok"></div>
        <div x-show="error" x-cloak class="alert-error" role="alert" x-text="error"></div>

        <div>
            <label for="pf-name" class="label">Ad soyad</label>
            <input id="pf-name" type="text" x-model="form.name" maxlength="150" class="input" :class="fieldError('name') && 'input-error'">
            <p class="field-error" x-show="fieldError('name')" x-text="fieldError('name')"></p>
        </div>

        <div>
            <label for="pf-email" class="label">E-posta</label>
            <input id="pf-email" type="email" x-model="form.email" maxlength="190" class="input" :class="fieldError('email') && 'input-error'">
            <p class="field-error" x-show="fieldError('email')" x-text="fieldError('email')"></p>
            @if ($user->isCustomer())
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">E-posta adresinizi değiştirirseniz yeni adresinizi yeniden doğrulamanız gerekir.</p>
            @endif
        </div>

        <div x-show="emailChanged" x-cloak>
            <label for="pf-password" class="label">Mevcut parola <span class="font-normal text-slate-500 dark:text-slate-400">(e-posta değişimi için)</span></label>
            <input id="pf-password" type="password" x-model="form.current_password" autocomplete="current-password" class="input" :class="fieldError('current_password') && 'input-error'">
            <p class="field-error" x-show="fieldError('current_password')" x-text="fieldError('current_password')"></p>
        </div>

        <div class="flex justify-end">
            <button type="submit" class="btn btn-primary" :disabled="busy || !changed" x-text="busy ? 'Kaydediliyor…' : 'Kaydet'"></button>
        </div>
    </form>
</section>

