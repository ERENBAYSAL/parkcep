@extends('layouts.app')

@section('title', 'Başvurular')
@section('heading', 'İşletme başvuruları')

@section('content')
    <div x-data="applicationsPage()" class="mx-auto max-w-6xl">
        <p class="max-w-2xl text-sm text-slate-500 dark:text-slate-400">Web sitesinden kayıt olan firmalar burada onayınızı bekler. Onaylamadan firma giriş yapamaz.</p>

        <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap gap-2" role="group" aria-label="Başvuru durumu">
                <template x-for="t in tabs" :key="t.key">
                    <button type="button" class="chip" :class="tab === t.key && 'is-on'" :aria-pressed="tab === t.key" @click="setTab(t.key)" x-text="t.label + (counts[t.key] !== undefined ? ' (' + counts[t.key] + ')' : '')"></button>
                </template>
            </div>

            <form @submit.prevent="load(1)" class="flex gap-2">
                <input type="search" x-model="search" maxlength="100" placeholder="Firma, vergi no veya e-posta" aria-label="Başvuru ara" class="input w-64">
                <button type="submit" class="btn btn-secondary">Ara</button>
            </form>
        </div>

        <div x-show="notice" x-cloak class="alert-success mt-4 flex items-center justify-between gap-3"><span x-text="notice"></span><button type="button" class="link text-sm" @click="notice = ''">Kapat</button></div>
        <div x-show="error" x-cloak class="alert-error mt-4" role="alert" x-text="error"></div>
        <div x-show="loading && items.length === 0" class="card mt-4 h-40 animate-pulse"></div>
        <div x-show="!loading && !error && items.length === 0" x-cloak class="card mt-4"><x-empty-state text="" x-text-from="emptyText()" /></div>

        <div class="mt-4 space-y-4">
            <template x-for="a in items" :key="a.id">
                <article class="card overflow-hidden">
                    <div class="grid lg:grid-cols-[minmax(0,1fr)_15rem]">
                        <div class="p-5 sm:p-6">
                            <h2 class="text-xl font-semibold" x-text="a.name"></h2>
                            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400" x-text="[a.company_type, [a.district, a.city].filter(Boolean).join(', ')].filter(Boolean).join(' · ')"></p>

                            <dl class="mt-5 grid gap-x-8 gap-y-4 text-sm sm:grid-cols-2">
                                <div><dt class="text-slate-500 dark:text-slate-400">Vergi numarası</dt><dd class="mt-0.5 text-base font-semibold" x-text="a.tax_number"></dd></div>
                                <div><dt class="text-slate-500 dark:text-slate-400">Vergi dairesi</dt><dd class="mt-0.5 font-medium" x-text="a.tax_office"></dd></div>
                                <div><dt class="text-slate-500 dark:text-slate-400">Telefon</dt><dd class="mt-0.5"><a class="link" :href="'tel:' + a.phone" x-text="phone(a.phone)"></a>
                                    <span class="badge ml-1" :class="a.phone_verified ? 'badge-green' : 'badge-amber'" x-text="a.phone_verified ? 'Doğrulandı' : 'Doğrulanmadı'"></span>
                                    <button type="button" class="link mt-1 block text-sm" :disabled="busy" @click="setPhoneVerified(a, !a.phone_verified)" x-text="a.phone_verified ? 'Doğrulamayı kaldır' : 'Aradım, telefon doğru'"></button></dd></div>
                                <div>
                                    <dt class="text-slate-500 dark:text-slate-400">E-posta</dt>
                                    <dd class="mt-0.5 break-all"><a class="link" :href="'mailto:' + a.email" x-text="a.email"></a>
                                        <span class="badge ml-1" :class="a.email_verified ? 'badge-green' : 'badge-amber'" x-text="a.email_verified ? 'Doğrulandı' : 'Doğrulanmadı'"></span></dd>
                                </div>
                                <div class="sm:col-span-2"><dt class="text-slate-500 dark:text-slate-400">Adres</dt><dd class="mt-0.5" x-text="[a.address, a.district, a.city].filter(Boolean).join(', ')"></dd></div>
                                <div x-show="a.review_note" class="sm:col-span-2"><dt class="text-slate-500 dark:text-slate-400">Ret gerekçesi</dt><dd class="mt-0.5" x-text="a.review_note"></dd></div>
                            </dl>
                        </div>

                        <div class="entry-side flex flex-col justify-between gap-5 p-5 sm:p-6">
                            <div class="text-sm">
                                <p class="text-slate-500 dark:text-slate-400">Başvuru</p>
                                <p class="font-medium" x-text="when(a.applied_at)"></p>
                                <p x-show="a.status === 'pending'" class="text-slate-500 dark:text-slate-400" x-text="ago(a.applied_at)"></p>
                                <template x-if="a.reviewed_at">
                                    <div class="mt-3">
                                        <p class="text-slate-500 dark:text-slate-400">İnceleme</p>
                                        <p class="font-medium" x-text="when(a.reviewed_at)"></p>
                                        <p class="text-slate-500 dark:text-slate-400" x-text="a.reviewed_by"></p>
                                    </div>
                                </template>
                                <p x-show="a.status === 'disabled'" class="mt-3"><span class="badge badge-red">Devre dışı</span></p>
                            </div>

                            <div class="space-y-2">
                                <button type="button" x-show="a.status === 'pending' || a.status === 'rejected'" class="btn btn-primary w-full" @click="ask(a, 'active')">Onayla</button>
                                <button type="button" x-show="a.status === 'pending'" class="btn btn-outline-danger w-full" @click="ask(a, 'rejected')">Reddet</button>
                                <a x-show="a.status === 'active' || a.status === 'disabled'" href="{{ route('platform.businesses') }}" class="btn btn-secondary w-full">İşletmelerde aç</a>
                            </div>
                        </div>
                    </div>
                </article>
            </template>
        </div>

        <div x-show="meta.last_page > 1" x-cloak class="mt-4 flex items-center justify-between text-sm">
            <span class="text-slate-500 dark:text-slate-400" x-text="'Sayfa ' + meta.current_page + ' / ' + meta.last_page"></span>
            <div class="flex gap-2">
                <button type="button" class="btn btn-secondary" :disabled="meta.current_page <= 1 || loading" @click="load(meta.current_page - 1)">Önceki</button>
                <button type="button" class="btn btn-secondary" :disabled="meta.current_page >= meta.last_page || loading" @click="load(meta.current_page + 1)">Sonraki</button>
            </div>
        </div>

        <x-modal show="review" title="Başvuru sonucu" max="max-w-lg" close="review = null">
            <template x-if="review">
                <form @submit.prevent="submitReview()" class="mt-4 space-y-4">
                    <p x-show="review.to === 'active'" class="text-sm"><b x-text="review.app.name"></b> onaylanacak. Firma başvuruda belirlediği e-posta ve parola ile giriş yapabilecek.</p>
                    <p x-show="review.to === 'active' && unverifiedText(review.app)" class="alert-warning" x-text="unverifiedText(review.app)"></p>

                    <div x-show="review.to === 'rejected'">
                        <p class="text-sm"><b x-text="review.app.name"></b> reddedilecek ve giriş yapamayacak.</p>
                        <label for="r-reason" class="label mt-4">Ret gerekçesi</label>
                        <textarea id="r-reason" rows="3" maxlength="500" x-model="reason" placeholder="Örn. vergi numarası firma adıyla eşleşmiyor" class="input" :class="reviewError && 'input-error'"></textarea>
                        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Gerekçe firmaya e-posta ile gönderilir.</p>
                    </div>

                    <p class="field-error" role="alert" x-show="reviewError" x-text="reviewError"></p>

                    <div class="flex justify-end gap-2">
                        <button type="button" class="btn btn-secondary" @click="review = null">Vazgeç</button>
                        <button type="submit" class="btn" :class="review.to === 'active' ? 'btn-primary' : 'btn-danger'" :disabled="busy" x-text="busy ? 'Kaydediliyor…' : (review.to === 'active' ? 'Onayla' : 'Reddet')"></button>
                    </div>
                </form>
            </template>
        </x-modal>
    </div>
@endsection
