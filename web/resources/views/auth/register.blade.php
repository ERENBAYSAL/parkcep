@extends('layouts.guest')

@section('title', 'İşletme hesabı oluştur')
@section('cardClass', 'is-wide')

@section('content')
    <div x-data="registerForm()">
        <h2 class="text-4xl font-semibold">İşletme hesabı oluşturun</h2>

        <div x-show="done" x-cloak>
            <div class="alert-success mt-4" role="status">Başvurunuz alındı. Firma bilgileriniz incelendikten sonra sonucu e-posta ile bildireceğiz; onaylanınca belirlediğiniz parolayla giriş yapabilirsiniz.</div>
            <a href="{{ route('login') }}" class="btn btn-primary mt-4 w-full">Giriş sayfasına dön</a>
        </div>

        <form x-show="!done" @submit.prevent="submit()" class="mt-2" novalidate>
            <p class="text-sm text-slate-500 dark:text-slate-400">Firma bilgilerinizi girin. Hesabınız, başvurunuz onaylanınca açılır.</p>

            <div x-show="error" x-cloak class="alert-error mt-4" role="alert" x-text="error"></div>

            <fieldset class="mt-6 grid gap-4 sm:grid-cols-2">
                <legend class="mb-3 text-base font-semibold">Firma bilgileri</legend>

                <div class="sm:col-span-2">
                    <label for="name" class="label">İşletme / firma adı</label>
                    <input id="name" type="text" x-model="form.name" required maxlength="150" autocomplete="organization" class="input" :class="err('name') && 'input-error'">
                    <p class="field-error" x-show="err('name')" x-text="err('name')"></p>
                </div>

                <div>
                    <label for="company_type" class="label">Şirket türü</label>
                    <select id="company_type" x-model="form.company_type" required class="input" :class="err('company_type') && 'input-error'">
                        <option value="">Seçin</option>
                        @foreach (\App\Enums\CompanyType::cases() as $type)
                            <option value="{{ $type->value }}">{{ $type->label() }}</option>
                        @endforeach
                    </select>
                    <p class="field-error" x-show="err('company_type')" x-text="err('company_type')"></p>
                </div>

                <div>
                    <label for="tax_office" class="label">Vergi dairesi</label>
                    <input id="tax_office" type="text" x-model="form.tax_office" required maxlength="100" class="input" :class="err('tax_office') && 'input-error'">
                    <p class="field-error" x-show="err('tax_office')" x-text="err('tax_office')"></p>
                </div>

                <div class="sm:col-span-2">
                    <label for="tax_number" class="label" x-text="form.company_type === 'sole' ? 'Vergi veya T.C. kimlik numarası' : 'Vergi numarası'">Vergi numarası</label>
                    <input id="tax_number" type="text" inputmode="numeric" maxlength="14" x-model="form.tax_number" required class="input" :class="err('tax_number') && 'input-error'">
                    <p class="field-error" x-show="err('tax_number')" x-text="err('tax_number')"></p>
                </div>
            </fieldset>

            <fieldset class="mt-7 grid gap-4 sm:grid-cols-2">
                <legend class="mb-3 text-base font-semibold">İletişim ve adres</legend>

                <div>
                    <label for="phone" class="label">Firma telefonu</label>
                    <input id="phone" type="tel" x-phone x-model="form.phone" required maxlength="20" autocomplete="tel" placeholder="0212 000 00 00" class="input" :class="err('phone') && 'input-error'">
                    <p class="field-error" x-show="err('phone')" x-text="err('phone')"></p>
                </div>

                <div>
                    <label for="email" class="label">Kurumsal e-posta</label>
                    <input id="email" type="email" x-model="form.email" required maxlength="190" autocomplete="username" placeholder="bilgi@firmaniz.com" class="input" :class="err('email') && 'input-error'">
                    <p class="field-error" x-show="err('email')" x-text="err('email')"></p>
                </div>

                <div>
                    <label for="city" class="label">İl</label>
                    <select id="city" x-model="form.city" required autocomplete="address-level1" class="input" :class="err('city') && 'input-error'">
                        <option value="">Seçin</option>
                        @foreach (\App\Support\Provinces::ALL as $province)
                            <option value="{{ $province }}">{{ $province }}</option>
                        @endforeach
                    </select>
                    <p class="field-error" x-show="err('city')" x-text="err('city')"></p>
                </div>

                <div>
                    <label for="district" class="label">İlçe</label>
                    <input id="district" type="text" x-model="form.district" required maxlength="60" autocomplete="address-level2" class="input" :class="err('district') && 'input-error'">
                    <p class="field-error" x-show="err('district')" x-text="err('district')"></p>
                </div>

                <div class="sm:col-span-2">
                    <label for="address" class="label">Açık adres</label>
                    <input id="address" type="text" x-model="form.address" required maxlength="255" autocomplete="street-address" placeholder="Mahalle, sokak, bina no" class="input" :class="err('address') && 'input-error'">
                    <p class="field-error" x-show="err('address')" x-text="err('address')"></p>
                </div>
            </fieldset>

            <fieldset class="mt-7 grid gap-4 sm:grid-cols-2">
                <legend class="mb-3 text-base font-semibold">Giriş parolası</legend>

                <div>
                    <label for="password" class="label">Parola</label>
                    <input id="password" type="password" x-model="form.password" required autocomplete="new-password" aria-describedby="password-hint" class="input" :class="err('password') && 'input-error'">
                    <p class="field-error" x-show="err('password')" x-text="err('password')"></p>
                </div>

                <div>
                    <label for="password_confirmation" class="label">Parola (tekrar)</label>
                    <input id="password_confirmation" type="password" x-model="form.password_confirmation" required autocomplete="new-password" class="input" :class="err('password_confirmation') && 'input-error'">
                    <p class="field-error" x-show="err('password_confirmation')" x-text="err('password_confirmation')"></p>
                </div>

                <p id="password-hint" class="text-xs text-slate-500 dark:text-slate-400 sm:col-span-2">En az 10 karakter; büyük harf, küçük harf ve rakam içermelidir. Giriş için kurumsal e-postanızı kullanırsınız.</p>
            </fieldset>

            <button type="submit" class="btn btn-primary mt-6 w-full" :disabled="loading" x-text="loading ? 'Gönderiliyor…' : 'Başvuruyu gönder'"></button>

            <p class="mt-4 text-center text-xs text-slate-500 dark:text-slate-400">Başvuruyu göndererek <a href="{{ route('legal.privacy') }}" class="link" data-privacy-open>Gizlilik ve KVKK Aydınlatma Metni</a>’ni okuduğunuzu onaylamış olursunuz.</p>
        </form>

        <p class="mt-6 text-center text-sm">Zaten hesabınız var mı? <a href="{{ route('login') }}" class="link">Giriş yapın</a></p>
    </div>
@endsection
