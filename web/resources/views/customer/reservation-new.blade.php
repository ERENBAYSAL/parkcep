@extends('layouts.app')

@section('title', 'Yeni rezervasyon')
@section('heading', 'Yeni rezervasyon')

@section('content')
    <div x-data="newReservation()" class="mx-auto max-w-5xl">
        {{-- Adımlar --}}
        <ol x-show="step <= 4" class="mb-6 flex flex-wrap items-center gap-2 text-sm">
            <template x-for="(label, i) in steps" :key="label">
                <li class="flex items-center gap-2">
                    <span class="flex h-6 w-6 items-center justify-center rounded-full text-xs font-bold" :class="step > i + 1 ? 'bg-emerald-500 text-white' : (step === i + 1 ? 'bg-indigo-600 text-white' : 'bg-slate-200 text-slate-500 dark:bg-slate-700 dark:text-slate-300')" x-text="step > i + 1 ? '✓' : i + 1"></span>
                    <span :class="step === i + 1 ? 'font-semibold' : 'text-slate-500 dark:text-slate-400'" x-text="label"></span>
                    <span x-show="i < steps.length - 1" class="mx-1 text-slate-300 dark:text-slate-600">›</span>
                </li>
            </template>
        </ol>

        {{-- 1. Otopark --}}
        <section x-show="step === 1">
            <div x-show="lotsError" x-cloak class="alert-error" role="alert" x-text="lotsError"></div>
            <p x-show="lotsLoading" class="text-sm text-slate-500 dark:text-slate-400">Otoparklar yükleniyor…</p>

            <div class="grid gap-4 sm:grid-cols-2">
                <template x-for="l in lots" :key="l.id">
                    <button type="button" @click="selectLot(l)" class="card card-hover p-6 text-left">
                        <span class="flex items-start justify-between gap-3">
                            <b class="font-display text-2xl font-semibold" x-text="l.name"></b>
                            <span class="badge shrink-0" :class="isOpen(l) ? 'badge-green' : 'badge-amber'" x-text="isOpen(l) ? 'Şu an açık' : 'Şu an kapalı'"></span>
                        </span>
                        <span class="mt-1 block text-slate-500 dark:text-slate-400" x-text="l.address || ''"></span>
                        <span class="mt-4 block text-sm text-slate-500 dark:text-slate-400" x-text="settingsText(l)"></span>
                    </button>
                </template>
            </div>

            <div x-show="!lotsLoading && !lotsError && lots.length === 0" x-cloak class="card">
                <x-empty-state text="Şu an rezervasyona açık otopark yok." />
            </div>
        </section>

        {{-- 2. Zaman ve araç --}}
        <section x-show="step === 2" x-cloak>
            <div class="card p-5" x-show="lot">
                <p class="font-semibold" x-text="lot ? lot.name : ''"></p>
                <p class="text-sm text-slate-500 dark:text-slate-400" x-text="lot && lot.address ? lot.address : ''"></p>

                <div x-show="vehicles.length === 0" x-cloak class="alert-warning mt-4">Rezervasyon için önce bir araç eklemeniz gerekiyor. <a href="{{ route('customer.vehicles') }}" class="link">Araç ekleyin</a>.</div>

                <form @submit.prevent="checkAvailability()" class="mt-5 grid gap-5 sm:grid-cols-2">
                    <div>
                        <label for="n-vehicle" class="label">Araç</label>
                        <select id="n-vehicle" x-model="vehicleId" class="input">
                            <option value="">Seçin</option>
                            <template x-for="v in vehicles" :key="v.id">
                                <option :value="v.id" x-text="plate(v.plate) + (v.brand ? ' · ' + v.brand : '')"></option>
                            </template>
                        </select>
                    </div>
                    <div>
                        <label for="n-start" class="label">Başlangıç (Türkiye saati)</label>
                        <input id="n-start" type="datetime-local" x-model="startLocal" class="input">
                    </div>

                    <fieldset class="sm:col-span-2">
                        <legend class="label">Süre</legend>
                        <div class="flex flex-wrap gap-2">
                            <template x-for="d in durationOptions()" :key="d">
                                <button type="button" class="chip" :class="Number(duration) === d && 'is-on'" :aria-pressed="Number(duration) === d" @click="duration = d" x-text="durationLabel(d)"></button>
                            </template>
                        </div>
                    </fieldset>

                    <p class="text-sm text-slate-500 dark:text-slate-400 sm:col-span-2" x-text="'Seçilen aralık: ' + (startLocal ? summaryTime() : '—')"></p>

                    <p class="field-error sm:col-span-2" x-show="availError" x-text="availError"></p>

                    <div class="flex justify-between gap-2 sm:col-span-2">
                        <button type="button" class="btn btn-secondary" @click="back()">Geri</button>
                        <button type="submit" class="btn btn-primary" :disabled="availBusy" x-text="availBusy ? 'Kontrol ediliyor…' : 'Müsait yerleri göster'"></button>
                    </div>
                </form>
            </div>
        </section>

        {{-- 3. Park planı --}}
        <section x-show="step === 3" x-cloak>
            <template x-if="availability">
                <div class="card p-5">
                    <div class="flex flex-wrap items-baseline justify-between gap-2">
                        <div>
                            <p class="font-semibold" x-text="lot.name"></p>
                            <p class="text-sm text-slate-500 dark:text-slate-400" x-text="summaryTime() + ' · ' + (selectedVehicle() ? plate(selectedVehicle().plate) : '')"></p>
                        </div>
                        <span class="badge" :class="availability.available_spots > 0 ? 'badge-green' : 'badge-red'" x-text="availability.available_spots + ' / ' + availability.total_spots + ' yer müsait'"></span>
                    </div>

                    <div x-show="availability.lot_closed" x-cloak class="alert-warning mt-4">Otopark bu aralıkta geçici olarak kapalı. Başka bir zaman seçin.</div>
                    <div x-show="availability.outside_hours" x-cloak class="alert-warning mt-4">Seçilen aralık otoparkın çalışma saatleri dışında. Başka bir zaman seçin.</div>
                    <div x-show="holdError" x-cloak class="alert-error mt-4" role="alert" x-text="holdError"></div>

                    <div class="mt-5 flex flex-wrap gap-4 text-xs text-slate-600 dark:text-slate-300">
                        <span class="inline-flex items-center gap-1.5"><span class="h-3.5 w-3.5 rounded-sm" style="background:#24523f"></span>Müsait</span>
                        <span class="inline-flex items-center gap-1.5"><span class="h-3.5 w-3.5 rounded-sm bg-paint"></span>Seçili</span>
                        <span class="inline-flex items-center gap-1.5"><span class="h-3.5 w-3.5 rounded-sm bg-slate-400"></span>Dolu / kapalı</span>
                    </div>

                    <div class="lot-floor mt-4">
                        <div class="lot-rows" :style="planStyle()">
                            <template x-for="s in positioned()" :key="s.id">
                                <button type="button" class="bay" :class="spotClass(s)" :style="spotStyle(s)" :disabled="!s.available" :aria-label="'Park yeri ' + s.code + (s.available ? ', müsait' : ', dolu')" :aria-pressed="spot && spot.id === s.id" @click="pick(s)">
                                    <template x-if="spot && spot.id === s.id"><x-car class="car-arrives" x-bind:style="'--car:' + paint(selectedVehicle()?.color)" /></template>
                                    <span x-text="s.code"></span>
                                </button>
                            </template>
                        </div>

                        <div class="mt-3 flex flex-wrap gap-2" x-show="unpositioned().length > 0" x-cloak>
                            <template x-for="s in unpositioned()" :key="s.id">
                                <button type="button" class="bay bay-loose" :class="spotClass(s)" :disabled="!s.available" @click="pick(s)" x-text="s.code"></button>
                            </template>
                        </div>
                    </div>

                    <div class="mt-6 flex flex-wrap items-center justify-between gap-3">
                        <button type="button" class="btn btn-secondary" @click="back()">Geri</button>
                        <div class="flex items-center gap-3">
                            <span class="text-sm text-slate-600 dark:text-slate-300" x-text="spot ? 'Seçilen yer: ' + spot.code : 'Bir park yeri seçin'"></span>
                            <button type="button" class="btn btn-primary" :disabled="!spot || holdBusy" @click="placeHold()" x-text="holdBusy ? 'Ayrılıyor…' : 'Bu yeri ayır'"></button>
                        </div>
                    </div>
                </div>
            </template>
        </section>

        {{-- 4. Onay --}}
        <section x-show="step === 4" x-cloak>
            <template x-if="hold">
                <div class="mx-auto max-w-2xl">
                    <div class="ticket is-wide">
                        <div class="ticket-top flex flex-col items-center justify-center text-center">
                            <div class="hold-ring" :class="remaining <= 30 && 'is-late'" role="timer" :aria-label="'Kalan süre ' + remainingText()">
                                <svg viewBox="0 0 100 100" aria-hidden="true"><circle cx="50" cy="50" r="45" /><circle cx="50" cy="50" r="45" pathLength="100" :style="{ strokeDasharray: remainingPercent() + ' 100' }" /></svg>
                                <p><b x-text="hold.parking_spot ? hold.parking_spot.code : ''"></b><span x-text="remainingText()"></span></p>
                            </div>
                            <p class="mt-4 text-chalk" x-text="remaining > 0 ? 'Yer sizin için ayrıldı. Halkadaki süre bitmeden onaylayın.' : 'Süre doldu, yer serbest bırakıldı.'"></p>
                        </div>
                        <div class="ticket-body">
                            <h2 class="text-2xl font-semibold" x-text="lot.name"></h2>
                            <p class="mt-1" x-text="summaryTime()"></p>
                            <p class="mt-3"><span class="plate plate-lg" x-text="plate(hold.vehicle.plate)"></span></p>
                            <p class="mt-5 flex flex-wrap items-baseline justify-between gap-2 border-t border-slate-200 pt-4 dark:border-slate-800"><span>Tahmini ücret</span><b class="font-display text-3xl font-bold" x-text="hold.estimated_fee ? hold.estimated_fee.formatted : 'Belirlenmemiş'"></b></p>
                            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Şimdi ödeme alınmaz. Kesin ücret çıkışta gerçek süreye göre hesaplanır.</p>
                        </div>
                    </div>

                    <p class="field-error mt-4" x-show="confirmError" x-text="confirmError"></p>
                    <p x-show="remaining === 0" x-cloak class="alert-warning mt-4">Yerin ayrılma süresi doldu. Geri dönüp yeniden yer seçin.</p>

                    <div class="mt-6 flex flex-wrap justify-between gap-3">
                        <button type="button" class="btn btn-secondary" @click="release()">Vazgeç</button>
                        <button type="button" class="btn btn-primary" :disabled="confirmBusy || remaining === 0" @click="confirm()" x-text="confirmBusy ? 'Onaylanıyor…' : 'Rezervasyonu onayla'"></button>
                    </div>
                </div>
            </template>
        </section>

        {{-- 5. Tamamlandı --}}
        <section x-show="step === 5" x-cloak>
            <template x-if="done">
                <div class="mx-auto max-w-md">
                    <h2 class="text-center text-3xl font-bold">Rezervasyonunuz onaylandı</h2>
                    <div class="ticket is-printed mt-5">
                        <div class="ticket-top">
                            <p class="font-display text-xl font-semibold" x-text="done.parking_lot ? done.parking_lot.name : ''"></p>
                            <div class="flex items-end justify-between gap-4"><span class="ticket-code" x-text="done.parking_spot ? done.parking_spot.code : ''"></span><span class="plate mb-2" x-text="plate(done.vehicle.plate)"></span></div>
                            <p class="text-chalk" x-text="when(done.starts_at)"></p>
                        </div>
                        <div class="ticket-body text-center">
                            <img x-show="qrImage" :src="qrImage" alt="Rezervasyon QR kodu" class="mx-auto h-60 w-60 rounded-2xl bg-white">
                            <p class="mt-3 font-display text-xl font-semibold">Girişte bu kodu gösterin</p>
                            <p class="text-sm text-slate-500 dark:text-slate-400">Kodu daha sonra “Rezervasyonlarım”dan da açabilirsiniz.</p>
                        </div>
                    </div>

                    <div class="mt-6 flex justify-center gap-2">
                        <a href="{{ route('customer.reservations') }}" class="btn btn-primary">Rezervasyonlarım</a>
                        <a href="{{ route('customer.reservations.new') }}" class="btn btn-secondary">Yeni rezervasyon</a>
                    </div>
                </div>
            </template>
        </section>
    </div>
@endsection
