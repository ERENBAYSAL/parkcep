@extends('layouts.app')

@section('title', 'Rezervasyonlarım')
@section('heading', 'Rezervasyonlarım')

@section('content')
    <div x-data="customerReservations()" class="mx-auto max-w-6xl">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex gap-2">
                <button type="button" class="chip" :class="tab === 'upcoming' && 'is-on'" :aria-pressed="tab === 'upcoming'" @click="setTab('upcoming')">Yaklaşan</button>
                <button type="button" class="chip" :class="tab === 'past' && 'is-on'" :aria-pressed="tab === 'past'" @click="setTab('past')">Geçmiş</button>
            </div>
            <a href="{{ route('customer.reservations.new') }}" class="btn btn-primary"><x-icon name="plus" size="h-4 w-4" /> Yeni rezervasyon</a>
        </div>

        <div x-show="notice" x-cloak class="alert-success mt-4 flex items-center justify-between gap-3">
            <span x-text="notice"></span>
            <button type="button" class="link text-sm" @click="notice = ''">Kapat</button>
        </div>
        <div x-show="error" x-cloak class="alert-error mt-4" role="alert" x-text="error"></div>

        <div class="mt-5 grid gap-3">
            <div x-show="loading" class="card h-28 animate-pulse"></div>

            <template x-for="r in rows" :key="r.id">
                <article class="stub" x-show="!loading">
                    <span class="stub-date" :class="tab === 'past' && 'is-past'"><b x-text="day(r.starts_at)"></b><span x-text="month(r.starts_at)"></span></span>
                    <div class="flex min-w-0 flex-1 flex-wrap items-center justify-between gap-x-6 gap-y-4 px-5 py-4">
                        <div class="min-w-0">
                            <h2 class="font-display text-xl font-semibold" x-text="r.parking_lot ? r.parking_lot.name : ''"></h2>
                            <p class="text-slate-500 dark:text-slate-400" x-text="when(r.starts_at) + ' – ' + clock(r.ends_at)"></p>
                            <p class="mt-2 flex flex-wrap items-center gap-2.5">
                                <span class="plate" x-text="plate(r.vehicle.plate)"></span>
                                <b x-show="r.parking_spot" x-text="r.parking_spot ? 'Yer ' + r.parking_spot.code : ''"></b>
                                <span x-show="r.estimated_fee" x-text="r.estimated_fee ? 'Tahmini ' + r.estimated_fee.formatted : ''"></span>
                                <span class="badge" :class="statusOf(r.status).cls" x-text="statusOf(r.status).label"></span>
                            </p>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <button type="button" x-show="r.can_cancel" x-cloak class="btn btn-outline-danger" @click="openCancel(r)">İptal</button>
                            <button type="button" x-show="canExtend(r)" x-cloak class="btn btn-secondary" @click="openExtend(r)">Uzat</button>
                            <button type="button" x-show="r.qr_code" x-cloak class="btn btn-primary" @click="openQr(r)">QR kodu</button>
                        </div>
                    </div>
                </article>
            </template>

            <div x-show="!loading && !error && rows.length === 0" x-cloak class="card"><x-empty-state text="Bu sekmede rezervasyon yok." /></div>
        </div>

        {{-- QR kodu --}}
        <x-modal show="qr.open" title="Giriş QR kodu" close="qr.open = false">
            <template x-if="qr.row">
                <div class="ticket mt-5">
                    <div class="ticket-top">
                        <p class="font-display text-xl font-semibold" x-text="qr.row.parking_lot ? qr.row.parking_lot.name : ''"></p>
                        <div class="flex items-end justify-between gap-4"><span class="ticket-code" x-text="qr.row.parking_spot ? qr.row.parking_spot.code : ''"></span><span class="plate mb-2" x-text="plate(qr.row.vehicle.plate)"></span></div>
                    </div>
                    <div class="ticket-body text-center">
                        <img :src="qr.image" alt="Rezervasyon QR kodu" class="mx-auto h-60 w-60 rounded-2xl bg-white">
                        <p class="mt-3 font-display text-xl font-semibold">Girişte bu kodu gösterin</p>
                        <p class="text-sm text-slate-500 dark:text-slate-400" x-text="'Geçerli: ' + when(qr.row.qr_valid_from) + ' – ' + (qr.row.qr_valid_until ? when(qr.row.qr_valid_until) : '')"></p>
                        <p class="text-sm text-slate-500 dark:text-slate-400">Kod yalnızca bir kez kullanılabilir.</p>
                        <p class="mt-3 break-all font-mono text-xs text-slate-500 dark:text-slate-400" x-text="qr.row.qr_code"></p>
                    </div>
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
