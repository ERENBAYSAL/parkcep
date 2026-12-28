@extends('layouts.app')

@section('title', 'Rezervasyonlar')
@section('heading', 'Rezervasyonlar')

@section('content')
    @php
        $user = auth()->user();
        $canCancel = $user->isBusinessAdmin();
        $canExtend = $user->hasStaffPermission(\App\Enums\StaffPermission::VehicleEntryExit);
    @endphp

    <div x-data="reservationsPage(@js($canCancel), @js($canExtend))" class="mx-auto max-w-6xl">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="text-sm text-slate-500 dark:text-slate-400">Müşterilerin yaptığı rezervasyonlar. Onaylanmamış geçici kilitler listelenmez.</p>
            @include('partials.lot-picker')
        </div>

        @include('partials.no-lots')

        <div x-show="lotsError" x-cloak class="alert-error mt-4" role="alert" x-text="lotsError"></div>

        <div x-show="lotId !== null" x-cloak>
            <div x-show="notice" x-cloak class="alert-success mt-4 flex items-center justify-between gap-3">
                <span x-text="notice"></span>
                <button type="button" class="link text-sm" @click="notice = ''">Kapat</button>
            </div>

            <div class="mt-4 flex flex-wrap gap-2" role="group" aria-label="Hızlı tarih seçimi">
                <template x-for="r in ranges" :key="r.key">
                    <button type="button" class="chip" :class="isRange(r) && 'is-on'" :aria-pressed="isRange(r)" @click="setRange(r)" x-text="r.label"></button>
                </template>
            </div>

            <form @submit.prevent="load(1)" class="card mt-4 flex flex-wrap items-end gap-3 p-4">
                <div>
                    <label for="f-status" class="label">Durum</label>
                    <select id="f-status" x-model="filters.status" class="input w-44">
                        <option value="">Tümü</option>
                        <template x-for="s in statuses" :key="s.key">
                            <option :value="s.key" x-text="s.label"></option>
                        </template>
                    </select>
                </div>
                <div>
                    <label for="f-from" class="label">Başlangıç tarihi</label>
                    <input id="f-from" type="date" x-model="filters.from" class="input">
                </div>
                <div>
                    <label for="f-to" class="label">Bitiş tarihi</label>
                    <input id="f-to" type="date" x-model="filters.to" class="input">
                </div>
                <button type="submit" class="btn btn-primary">Filtrele</button>
                <button type="button" class="btn btn-secondary" @click="clearFilters()">Temizle</button>
            </form>

            <div x-show="error" x-cloak class="alert-error mt-4" role="alert" x-text="error"></div>

            <div class="card mt-4 overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead class="bg-slate-50 text-left text-xs text-slate-500 dark:bg-slate-900/60 dark:text-slate-400">
                            <tr>
                                <th scope="col" class="px-5 py-3 font-medium">Zaman</th>
                                <th scope="col" class="px-5 py-3 font-medium">Plaka</th>
                                <th scope="col" class="px-5 py-3 font-medium">Müşteri</th>
                                <th scope="col" class="px-5 py-3 font-medium">Yer</th>
                                <th scope="col" class="px-5 py-3 font-medium">Durum</th>
                                <th scope="col" class="cell-actions px-5 py-3 text-right font-medium">İşlem</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            <template x-if="loading">
                                <tr><td colspan="6" class="px-5 py-10 text-center text-slate-500 dark:text-slate-400">Yükleniyor…</td></tr>
                            </template>

                            <template x-for="r in rows" :key="r.id">
                                <tr>
                                    <td class="whitespace-nowrap px-5 py-3 font-medium" x-text="range(r)"></td>
                                    <td class="whitespace-nowrap px-5 py-3"><span class="plate" x-text="plate(r.vehicle.plate)"></span></td>
                                    <td class="px-5 py-3" x-text="r.customer ? r.customer.name : '—'"></td>
                                    <td class="px-5 py-3 text-slate-500 dark:text-slate-400" x-text="r.parking_spot ? r.parking_spot.code : '—'"></td>
                                    <td class="px-5 py-3">
                                        <span class="badge" :class="statusOf(r.status).cls" x-text="statusOf(r.status).label"></span>
                                        <p x-show="r.status === 'cancelled' && r.cancelled_at" x-cloak class="mt-1 text-xs text-slate-500 dark:text-slate-400" x-text="r.cancelled_at ? when(r.cancelled_at) : ''"></p>
                                    </td>
                                    <td class="cell-actions whitespace-nowrap px-5 py-3 text-right">
                                        <button type="button" x-show="canExtendRow(r)" x-cloak class="link mr-3 text-sm" @click="openExtend(r)">Uzat</button>
                                        <button type="button" x-show="canCancelRow(r)" x-cloak class="text-sm font-medium text-red-600 hover:text-red-500 dark:text-red-400" @click="openCancel(r)">İptal et</button>
                                    </td>
                                </tr>
                            </template>

                            <template x-if="!loading && !error && rows.length === 0">
                                <tr><td colspan="6"><x-empty-state text="Bu tarihlerde rezervasyon yok." /></td></tr>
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

        {{-- Uzatma --}}
        <x-modal show="extendTarget" title="Rezervasyonu uzat" close="extendTarget = null; extendResult = null; extendConflict = null">
            <template x-if="extendTarget">
                <div class="mt-4 space-y-4">
                    <p class="text-sm text-slate-600 dark:text-slate-300">
                        <span class="plate" x-text="plate(extendTarget.vehicle.plate)"></span> ·
                        <span x-text="extendTarget.parking_spot ? extendTarget.parking_spot.code : ''"></span> ·
                        <span x-text="range(extendTarget)"></span>
                    </p>

                    <div x-show="extendResult" x-cloak class="alert-success">
                        <p>Rezervasyon uzatıldı. Yeni bitiş: <b x-text="extendResult ? when(extendResult.new_ends_at) : ''"></b></p>
                        <p class="mt-1 text-xs" x-show="extendResult && extendResult.additional_estimated_fee" x-text="extendResult && extendResult.additional_estimated_fee ? 'Tahmini ek ücret: ' + extendResult.additional_estimated_fee.formatted + ' (bağlayıcı değil; kesin ücret çıkışta hesaplanır)' : ''"></p>
                    </div>

                    <div x-show="extendConflict" x-cloak class="alert-warning">
                        <template x-if="extendConflict">
                            <div>
                                <p class="font-medium">Uzatma yapılamadı</p>
                                <p class="mt-1" x-text="extendConflict.reason"></p>
                                <p class="mt-1">En fazla <b x-text="extendConflict.max"></b> dakika uzatılabilir.</p>

                                <ul x-show="extendConflict.reservations.length > 0" class="mt-3 divide-y divide-amber-200/60 text-xs dark:divide-amber-500/20">
                                    <template x-for="c in extendConflict.reservations" :key="c.id">
                                        <li class="flex justify-between gap-3 py-1.5">
                                            <span class="font-medium" x-text="c.customer ? c.customer.name : 'Müşteri'"></span>
                                            <span x-text="range(c)"></span>
                                        </li>
                                    </template>
                                </ul>

                                <p x-show="extendConflict.closure" class="mt-2 text-xs" x-text="extendConflict.closure ? 'Kapanış: ' + when(extendConflict.closure.starts_at) + ' → ' + when(extendConflict.closure.ends_at) : ''"></p>
                                <p class="mt-2 text-xs">Müşteriyi bilgilendirin; aracın çıkışı veya park yerinin değişmesi gerekebilir.</p>
                            </div>
                        </template>
                    </div>

                    <p class="field-error" x-show="extendError" x-text="extendError"></p>

                    <form @submit.prevent="submitExtend()" x-show="!extendResult" class="space-y-3">
                        <div x-show="isFixed()">
                            <label for="x-fixed" class="label">Uzatma süresi</label>
                            <select id="x-fixed" x-model="extendMinutes" class="input">
                                <template x-for="o in extendOptions()" :key="o">
                                    <option :value="o" x-text="o + ' dakika'"></option>
                                </template>
                            </select>
                        </div>

                        <div x-show="!isFixed()">
                            <label for="x-min" class="label">Uzatma süresi (dakika)</label>
                            <input id="x-min" type="number" min="15" step="15" x-model="extendMinutes" class="input">
                            <div class="mt-2 flex flex-wrap gap-2">
                                <template x-for="o in extendOptions()" :key="'q' + o">
                                    <button type="button" class="btn btn-secondary px-2.5 py-1 text-xs" @click="extendMinutes = o" x-text="'+' + o + ' dk'"></button>
                                </template>
                            </div>
                        </div>

                        <p class="text-xs text-slate-500 dark:text-slate-400">Uzatılan aralık; aynı yerdeki diğer rezervasyonlar, aboneler, otopark kapanışları ve aracın başka rezervasyonlarıyla karşılaştırılır.</p>

                        <div class="flex justify-end gap-2">
                            <button type="button" class="btn btn-secondary" @click="extendTarget = null; extendConflict = null">Vazgeç</button>
                            <button type="submit" class="btn btn-primary" :disabled="extendBusy" x-text="extendBusy ? 'Kontrol ediliyor…' : 'Uzat'"></button>
                        </div>
                    </form>

                    <div x-show="extendResult" x-cloak class="flex justify-end">
                        <button type="button" class="btn btn-primary" @click="extendTarget = null; extendResult = null">Kapat</button>
                    </div>
                </div>
            </template>
        </x-modal>

        {{-- İptal --}}
        <x-modal show="cancelTarget" title="Rezervasyonu iptal et" close="cancelTarget = null">
            <template x-if="cancelTarget">
                <form @submit.prevent="submitCancel()" class="mt-4 space-y-4">
                    <p class="text-sm text-slate-600 dark:text-slate-300">
                        <span class="plate" x-text="plate(cancelTarget.vehicle.plate)"></span> ·
                        <span x-text="cancelTarget.customer ? cancelTarget.customer.name : ''"></span> ·
                        <span x-text="range(cancelTarget)"></span>
                    </p>

                    <div class="alert-warning">Müşteri iptal sınırı yöneticiye uygulanmaz. Müşteriye iptal bildirimi gönderilir ve gerekçe iletilir.</div>

                    <div>
                        <label for="c-reason" class="label">Gerekçe</label>
                        <textarea id="c-reason" rows="3" maxlength="255" x-model="cancelReason" required class="input" :class="cancelError && 'input-error'"></textarea>
                        <p class="field-error" x-show="cancelError" x-text="cancelError"></p>
                    </div>

                    <div class="flex justify-end gap-2">
                        <button type="button" class="btn btn-secondary" @click="cancelTarget = null">Vazgeç</button>
                        <button type="submit" class="btn btn-danger" :disabled="cancelBusy" x-text="cancelBusy ? 'İptal ediliyor…' : 'Rezervasyonu iptal et'"></button>
                    </div>
                </form>
            </template>
        </x-modal>
    </div>
@endsection
