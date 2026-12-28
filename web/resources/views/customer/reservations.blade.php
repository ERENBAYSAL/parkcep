@extends('layouts.app')

@section('title', 'Rezervasyonlarım')
@section('heading', 'Rezervasyonlarım')

@section('content')
    <div x-data="customerReservations()" class="mx-auto max-w-6xl">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex gap-1">
                <button type="button" @click="setTab('upcoming')" :class="tab === 'upcoming' ? 'bg-indigo-50 text-indigo-700 dark:bg-indigo-500/10 dark:text-indigo-300' : 'text-slate-500 hover:text-slate-700 dark:text-slate-400 dark:hover:text-slate-200'" class="rounded-lg px-3 py-1.5 text-sm font-medium">Yaklaşan</button>
                <button type="button" @click="setTab('past')" :class="tab === 'past' ? 'bg-indigo-50 text-indigo-700 dark:bg-indigo-500/10 dark:text-indigo-300' : 'text-slate-500 hover:text-slate-700 dark:text-slate-400 dark:hover:text-slate-200'" class="rounded-lg px-3 py-1.5 text-sm font-medium">Geçmiş</button>
            </div>
            <a href="{{ route('customer.reservations.new') }}" class="btn btn-primary"><x-icon name="plus" size="h-4 w-4" /> Yeni rezervasyon</a>
        </div>

        <div x-show="notice" x-cloak class="alert-success mt-4 flex items-center justify-between gap-3">
            <span x-text="notice"></span>
            <button type="button" class="link text-sm" @click="notice = ''">Kapat</button>
        </div>
        <div x-show="error" x-cloak class="alert-error mt-4" role="alert" x-text="error"></div>

        <div class="card mt-4 overflow-hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-slate-50 text-left text-xs text-slate-500 dark:bg-slate-900/60 dark:text-slate-400">
                        <tr>
                            <th scope="col" class="px-5 py-3 font-medium">Zaman</th>
                            <th scope="col" class="px-5 py-3 font-medium">Plaka</th>
                            <th scope="col" class="px-5 py-3 font-medium">Otopark / Yer</th>
                            <th scope="col" class="px-5 py-3 font-medium">Tahmini ücret</th>
                            <th scope="col" class="px-5 py-3 font-medium">Durum</th>
                            <th scope="col" class="cell-actions px-5 py-3 text-right font-medium">İşlem</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        <template x-if="loading">
                            <tr><td colspan="6" class="px-5 py-8 text-center text-slate-500 dark:text-slate-400">Yükleniyor…</td></tr>
                        </template>

                        <template x-for="r in rows" :key="r.id">
                            <tr>
                                <td class="whitespace-nowrap px-5 py-3 font-medium" x-text="when(r.starts_at) + ' – ' + clock(r.ends_at)"></td>
                                <td class="whitespace-nowrap px-5 py-3"><span class="plate" x-text="plate(r.vehicle.plate)"></span></td>
                                <td class="px-5 py-3 text-slate-500 dark:text-slate-400" x-text="(r.parking_lot ? r.parking_lot.name : '') + (r.parking_spot ? ' · ' + r.parking_spot.code : '')"></td>
                                <td class="whitespace-nowrap px-5 py-3" x-text="r.estimated_fee ? r.estimated_fee.formatted : '—'"></td>
                                <td class="px-5 py-3"><span class="badge" :class="statusOf(r.status).cls" x-text="statusOf(r.status).label"></span></td>
                                <td class="cell-actions whitespace-nowrap px-5 py-3 text-right">
                                    <button type="button" x-show="r.qr_code" x-cloak class="link mr-3 text-sm" @click="openQr(r)">QR kodu</button>
                                    <button type="button" x-show="canExtend(r)" x-cloak class="link mr-3 text-sm" @click="openExtend(r)">Uzat</button>
                                    <button type="button" x-show="r.can_cancel" x-cloak class="text-sm font-semibold text-rose-600 hover:underline dark:text-rose-400" @click="openCancel(r)">İptal</button>
                                </td>
                            </tr>
                        </template>

                        <template x-if="!loading && !error && rows.length === 0">
                            <tr><td colspan="6"><x-empty-state text="Bu sekmede rezervasyon yok." /></td></tr>
                        </template>
                    </tbody>
                </table>
            </div>
        </div>

        {{-- QR kodu --}}
        <x-modal show="qr.open" title="Giriş QR kodu" close="qr.open = false">
            <template x-if="qr.row">
                <div class="mt-4 text-center">
                    <img :src="qr.image" alt="Rezervasyon QR kodu" class="mx-auto h-64 w-64 rounded-lg border border-slate-200">
                    <p class="mt-3"><span class="plate" x-text="plate(qr.row.vehicle.plate)"></span></p>
                    <p class="text-xs text-slate-500 dark:text-slate-400" x-text="(qr.row.parking_lot ? qr.row.parking_lot.name : '') + (qr.row.parking_spot ? ' · ' + qr.row.parking_spot.code : '')"></p>
                    <p class="mt-2 text-xs text-slate-500 dark:text-slate-400" x-text="'Geçerlilik: ' + when(qr.row.qr_valid_from) + ' – ' + (qr.row.qr_valid_until ? when(qr.row.qr_valid_until) : '')"></p>
                    <p class="mt-3 break-all rounded-lg bg-slate-50 p-2 font-mono text-[11px] text-slate-500 dark:bg-slate-800/60 dark:text-slate-400" x-text="qr.row.qr_code"></p>
                    <p class="mt-3 text-xs text-slate-500 dark:text-slate-400">Girişte bu kodu görevliye okutun. Kod yalnızca bir kez kullanılabilir.</p>
                    <button type="button" class="btn btn-secondary mt-4" @click="qr.open = false">Kapat</button>
                </div>
            </template>
        </x-modal>

        {{-- Uzatma --}}
        <x-modal show="ext.open" title="Rezervasyonu uzat" close="ext.open = false">
            <template x-if="ext.row">
                <form @submit.prevent="submitExtend()" class="mt-4 space-y-4">
                    <p class="text-sm text-slate-600 dark:text-slate-300">Mevcut bitiş: <b x-text="when(ext.row.ends_at)"></b></p>

                    <div>
                        <label for="ext-extra" class="label">Ek süre</label>
                        <select id="ext-extra" x-model="ext.extra" class="input">
                            <option value="15">15 dakika</option>
                            <option value="30">30 dakika</option>
                            <option value="60">1 saat</option>
                            <option value="120">2 saat</option>
                        </select>
                    </div>

                    <div x-show="ext.error" x-cloak class="alert-warning" role="alert">
                        <p x-text="ext.error"></p>
                        <button type="button" x-show="ext.max" x-cloak class="link mt-2 text-sm" :disabled="ext.busy" @click="applyMaxExtension()" x-text="'En fazla ' + ext.max + ' dakika uzat'"></button>
                    </div>

                    <div class="flex justify-end gap-2">
                        <button type="button" class="btn btn-secondary" @click="ext.open = false">Vazgeç</button>
                        <button type="submit" class="btn btn-primary" :disabled="ext.busy" x-text="ext.busy ? 'İşleniyor…' : 'Uzat'"></button>
                    </div>
                </form>
            </template>
        </x-modal>

        {{-- İptal --}}
        <x-modal show="cancel.open" title="Rezervasyonu iptal et" close="cancel.open = false">
            <template x-if="cancel.row">
                <form @submit.prevent="submitCancel()" class="mt-4 space-y-4">
                    <p class="text-sm text-slate-600 dark:text-slate-300"><span class="plate" x-text="plate(cancel.row.vehicle.plate)"></span> için <b x-text="when(cancel.row.starts_at)"></b> rezervasyonu iptal edilecek.</p>
                    <div>
                        <label for="c-reason" class="label">Neden <span class="font-normal text-slate-500 dark:text-slate-400">(ops.)</span></label>
                        <input id="c-reason" type="text" maxlength="255" x-model="cancel.reason" class="input">
                    </div>
                    <p class="field-error" x-show="cancel.error" x-text="cancel.error"></p>
                    <div class="flex justify-end gap-2">
                        <button type="button" class="btn btn-secondary" @click="cancel.open = false">Vazgeç</button>
                        <button type="submit" class="btn btn-danger" :disabled="cancel.busy" x-text="cancel.busy ? 'İptal ediliyor…' : 'Rezervasyonu iptal et'"></button>
                    </div>
                </form>
            </template>
        </x-modal>
    </div>
@endsection
