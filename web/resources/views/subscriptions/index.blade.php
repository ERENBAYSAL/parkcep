@extends('layouts.app')

@section('title', 'Abonelikler')
@section('heading', 'Abonelikler')

@section('content')
    <div x-data="subscriptionsPage()" class="mx-auto max-w-6xl">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="max-w-2xl text-sm text-slate-500 dark:text-slate-400">Aboneli araçlar, abonelik süresi içinde bedelsiz park eder; süre aşımı normal tarifeyle ücretlenir. Satış tahsilatı abonelik kaydında tutulur.</p>
            @include('partials.lot-picker')
        </div>

        @include('partials.no-lots')

        <div x-show="lotsError" x-cloak class="alert-error mt-4" role="alert" x-text="lotsError"></div>

        <div x-show="lotId !== null" x-cloak>
            <div x-show="notice" x-cloak class="alert-success mt-4 flex items-center justify-between gap-3">
                <span x-text="notice"></span>
                <button type="button" class="link text-sm" @click="notice = ''">Kapat</button>
            </div>

            <div class="card mt-4 flex flex-wrap items-center justify-between gap-3 p-4">
                <div>
                    <p class="text-xs text-slate-500 dark:text-slate-400">Abonelik modeli</p>
                    <p class="font-medium" x-text="modelText()"></p>
                </div>

                <div class="flex flex-wrap gap-2">
                    <a :href="'/parking-lots/' + lotId" class="btn btn-secondary px-3 py-1.5">Modeli değiştir</a>
                    <button type="button" class="btn btn-primary px-3 py-1.5" :disabled="!model()" @click="openCreate()">
                        <x-icon name="plus" size="h-4 w-4" /> Yeni abonelik
                    </button>
                </div>
            </div>

            <div x-show="!model()" x-cloak class="alert-warning mt-4">Bu otopark abonelik satmıyor. Satış yapmak için Otopark ayarları sekmesinden bir abonelik modeli seçin.</div>

            <form @submit.prevent="load(1)" class="card mt-4 flex flex-wrap items-end gap-3 p-4">
                <div>
                    <label for="s-status" class="label">Durum</label>
                    <select id="s-status" x-model="filters.status" class="input w-48">
                        <option value="">Tümü</option>
                        <template x-for="s in statuses" :key="s.key">
                            <option :value="s.key" x-text="s.label"></option>
                        </template>
                    </select>
                </div>
                <div>
                    <label for="s-plate" class="label">Plaka</label>
                    <input id="s-plate" type="text" x-plate x-model="filters.plate" maxlength="12" placeholder="34 ABC 123" class="input w-40 uppercase">
                </div>
                <button type="submit" class="btn btn-primary">Filtrele</button>
                <button type="button" class="btn btn-secondary" @click="filters = { status: '', plate: '' }; load(1)">Temizle</button>
            </form>

            <div x-show="error" x-cloak class="alert-error mt-4" role="alert" x-text="error"></div>

            <div class="card mt-4 overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead class="bg-slate-50 text-left text-xs text-slate-500 dark:bg-slate-900/60 dark:text-slate-400">
                            <tr>
                                <th scope="col" class="px-5 py-3 font-medium">Plaka</th>
                                <th scope="col" class="px-5 py-3 font-medium">Müşteri</th>
                                <th scope="col" class="px-5 py-3 font-medium">Dönem</th>
                                <th scope="col" class="px-5 py-3 font-medium">Geçerlilik</th>
                                <th scope="col" class="px-5 py-3 font-medium">Yer</th>
                                <th scope="col" class="px-5 py-3 font-medium">Ücret</th>
                                <th scope="col" class="px-5 py-3 font-medium">Durum</th>
                                <th scope="col" class="cell-actions px-5 py-3 text-right font-medium">İşlem</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            <template x-if="loading">
                                <tr><td colspan="8" class="px-5 py-10 text-center text-slate-500 dark:text-slate-400">Yükleniyor…</td></tr>
                            </template>

                            <template x-for="r in rows" :key="r.id">
                                <tr>
                                    <td class="whitespace-nowrap px-5 py-3"><span class="plate" x-text="plate(r.plate)"></span></td>
                                    <td class="px-5 py-3" x-text="r.customer ? r.customer.name : '—'"></td>
                                    <td class="px-5 py-3" x-text="periodLabel(r.period)"></td>
                                    <td class="whitespace-nowrap px-5 py-3 text-slate-500 dark:text-slate-400" x-text="when(r.starts_at) + ' → ' + when(r.ends_at)"></td>
                                    <td class="px-5 py-3" x-text="r.parking_spot ? r.parking_spot.code : 'Genel'"></td>
                                    <td class="whitespace-nowrap px-5 py-3"><span class="font-medium" x-text="r.formatted"></span> <span class="text-xs text-slate-500 dark:text-slate-400" x-text="'· ' + methodLabel(r.payment_method)"></span></td>
                                    <td class="px-5 py-3">
                                        <span class="badge" :class="statusOf(r).cls" x-text="statusOf(r).label"></span>
                                        <p x-show="r.status === 'cancelled' && r.cancel_reason" x-cloak class="mt-1 max-w-48 truncate text-xs text-slate-500 dark:text-slate-400" :title="r.cancel_reason" x-text="r.cancel_reason"></p>
                                    </td>
                                    <td class="cell-actions whitespace-nowrap px-5 py-3 text-right">
                                        <button type="button" x-show="r.status === 'active' || r.status === 'upcoming'" x-cloak class="text-sm font-medium text-red-600 hover:text-red-500 dark:text-red-400" @click="openCancel(r)">İptal et</button>
                                    </td>
                                </tr>
                            </template>

                            <template x-if="!loading && !error && rows.length === 0">
                                <tr><td colspan="8" class="px-5 py-10 text-center text-slate-500 dark:text-slate-400">Bu filtrelerle abonelik bulunamadı.</td></tr>
                            </template>
                        </tbody>
                    </table>
                </div>

                <div x-show="meta.last_page > 1" x-cloak class="flex items-center justify-between border-t border-slate-200 px-5 py-3 text-sm dark:border-slate-800">
                    <span class="text-slate-500 dark:text-slate-400" x-text="'Sayfa ' + meta.current_page + ' / ' + meta.last_page + ' · ' + meta.total + ' kayıt'"></span>
                    <div class="flex gap-2">
                        <button type="button" class="btn btn-secondary px-3 py-1.5" :disabled="meta.current_page <= 1 || loading" @click="load(meta.current_page - 1)">Önceki</button>
                        <button type="button" class="btn btn-secondary px-3 py-1.5" :disabled="meta.current_page >= meta.last_page || loading" @click="load(meta.current_page + 1)">Sonraki</button>
                    </div>
                </div>
            </div>
        </div>

        @include('subscriptions.partials.refunds')

        {{-- Yeni abonelik --}}
        <x-modal show="createOpen" title="Yeni abonelik" max="max-w-lg">
            <form @submit.prevent="create()" class="mt-4 space-y-4">
                <div x-show="formError" x-cloak class="alert-error" role="alert" x-text="formError"></div>

                <div>
                    <label for="n-email" class="label">Müşteri e-postası</label>
                    <input id="n-email" type="email" x-ref="email" x-model="form.customer_email" required class="input" :class="err('customer_email') && 'input-error'">
                    <p class="field-error" x-show="err('customer_email')" x-text="err('customer_email')"></p>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Müşterinin mobil uygulamada kayıtlı hesabı olmalı.</p>
                </div>

                <div>
                    <label for="n-plate" class="label">Plaka</label>
                    <input id="n-plate" type="text" x-plate x-model="form.plate" maxlength="12" required placeholder="34 ABC 123" class="input uppercase" :class="err('plate') && 'input-error'">
                    <p class="field-error" x-show="err('plate')" x-text="err('plate')"></p>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Plaka, müşterinin kayıtlı araçlarından biri olmalı.</p>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="n-period" class="label">Dönem</label>
                        <select id="n-period" x-model="form.period" class="input" :class="err('period') && 'input-error'">
                            <template x-for="p in periods" :key="p.key">
                                <option :value="p.key" x-text="p.label"></option>
                            </template>
                        </select>
                        <p class="field-error" x-show="err('period')" x-text="err('period')"></p>
                    </div>

                    <div>
                        <label for="n-method" class="label">Tahsilat yöntemi</label>
                        <select id="n-method" x-model="form.payment_method" class="input" :class="err('payment_method') && 'input-error'">
                            <option value="cash">Nakit</option>
                            <option value="card">Kart (yalnızca kayıt)</option>
                        </select>
                        <p class="field-error" x-show="err('payment_method')" x-text="err('payment_method')"></p>
                    </div>
                </div>

                <p class="text-sm font-medium" :class="priceHint().ok ? 'text-emerald-600 dark:text-emerald-400' : 'text-amber-600 dark:text-amber-400'" x-text="priceHint().text"></p>

                <div x-show="model() === 'fixed_spot'" x-cloak>
                    <label for="n-spot" class="label">Park yeri</label>
                    <select id="n-spot" x-model="form.spot_id" class="input" :class="err('spot_id') && 'input-error'">
                        <option value="">Park yeri seçin</option>
                        <template x-for="s in spots" :key="s.id">
                            <option :value="s.id" x-text="s.code"></option>
                        </template>
                    </select>
                    <p class="field-error" x-show="err('spot_id')" x-text="err('spot_id')"></p>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Atanan yer, abonelik süresince rezervasyona ve rezervasyonsuz girişe kapanır.</p>
                </div>

                <div>
                    <label for="n-start" class="label">Başlangıç <span class="font-normal text-slate-500 dark:text-slate-400">(ops.)</span></label>
                    <input id="n-start" type="datetime-local" x-model="form.starts_at" class="input" :class="err('starts_at') && 'input-error'">
                    <p class="field-error" x-show="err('starts_at')" x-text="err('starts_at')"></p>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Boş bırakırsanız hemen başlar. En fazla 90 gün sonrasına planlanabilir.</p>
                </div>

                <div class="flex justify-end gap-2">
                    <button type="button" class="btn btn-secondary" @click="createOpen = false">Vazgeç</button>
                    <button type="submit" class="btn btn-primary" :disabled="saving" x-text="saving ? 'Kaydediliyor…' : 'Aboneliği oluştur'"></button>
                </div>
            </form>
        </x-modal>

        {{-- İptal --}}
        <x-modal show="cancelTarget" title="Aboneliği iptal et" close="cancelTarget = null">
            <template x-if="cancelTarget">
                <form @submit.prevent="submitCancel()" class="mt-4 space-y-4">
                    <p class="text-sm text-slate-600 dark:text-slate-300">
                        <span class="plate" x-text="plate(cancelTarget.plate)"></span> ·
                        <span x-text="cancelTarget.customer ? cancelTarget.customer.name : ''"></span> ·
                        <span x-text="periodLabel(cancelTarget.period) + ' · ' + cancelTarget.formatted"></span>
                    </p>

                    <div class="alert-warning">İçeride aracı varsa abonelik kapsamı iptal anında sona erer; sonrasındaki süre normal tarifeyle ücretlenir.</div>

                    <div class="rounded-lg bg-slate-50 p-3 text-sm dark:bg-slate-800/60">
                        <p class="text-xs text-slate-500 dark:text-slate-400" x-text="'İade kuralı: ' + refundRuleText()"></p>
                        <template x-if="cancelPreview">
                            <p class="mt-1">İade: <b x-text="cancelPreview.refund_formatted"></b> · Kesinti: <b x-text="cancelPreview.retained_formatted"></b></p>
                        </template>
                        <p x-show="cancelPreviewError" x-cloak class="field-error" x-text="cancelPreviewError"></p>
                        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">İade yalnızca kayıt altına alınır; parayı siz iade eder ve “İade kayıtları”ndan işaretlersiniz.</p>
                    </div>

                    <div>
                        <label for="sc-reason" class="label">Gerekçe</label>
                        <textarea id="sc-reason" rows="3" maxlength="255" x-model="cancelReason" required class="input" :class="cancelError && 'input-error'"></textarea>
                        <p class="field-error" x-show="cancelError" x-text="cancelError"></p>
                    </div>

                    <div class="flex justify-end gap-2">
                        <button type="button" class="btn btn-secondary" @click="cancelTarget = null">Vazgeç</button>
                        <button type="submit" class="btn btn-danger" :disabled="cancelBusy" x-text="cancelBusy ? 'İptal ediliyor…' : 'Aboneliği iptal et'"></button>
                    </div>
                </form>
            </template>
        </x-modal>
    </div>
@endsection
