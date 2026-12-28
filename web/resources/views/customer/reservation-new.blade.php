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
                    <button type="button" @click="selectLot(l)" class="card card-hover p-5 text-left">
                        <div class="flex items-start justify-between gap-3">
                            <span class="stat-icon stat-blue"><x-icon name="parking" /></span>
                            <span class="badge" :class="isOpen(l) ? 'badge-green' : 'badge-amber'" x-text="isOpen(l) ? 'Şu an açık' : 'Şu an kapalı'"></span>
                        </div>
                        <p class="mt-3 font-semibold" x-text="l.name"></p>
                        <p class="text-sm text-slate-500 dark:text-slate-400" x-text="l.address || ''"></p>
                        <p class="mt-2 text-xs text-slate-500 dark:text-slate-400" x-text="settingsText(l)"></p>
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

                <form @submit.prevent="checkAvailability()" class="mt-5 grid gap-4 sm:grid-cols-3">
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
                    <div>
                        <label for="n-duration" class="label">Süre</label>
                        <select id="n-duration" x-model="duration" class="input">
                            <template x-for="d in durationOptions()" :key="d">
                                <option :value="d" x-text="durationLabel(d)"></option>
                            </template>
                        </select>
                    </div>

                    <p class="text-sm text-slate-500 dark:text-slate-400 sm:col-span-3" x-text="'Seçilen aralık: ' + (startLocal ? summaryTime() : '—')"></p>

                    <p class="field-error sm:col-span-3" x-show="availError" x-text="availError"></p>

                    <div class="flex justify-between gap-2 sm:col-span-3">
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
                        <span class="inline-flex items-center gap-1.5"><span class="h-3.5 w-3.5 rounded-sm" style="background:#1c6b46"></span>Müsait</span>
                        <span class="inline-flex items-center gap-1.5"><span class="h-3.5 w-3.5 rounded-sm bg-indigo-600 ring-2 ring-paint"></span>Seçili</span>
                        <span class="inline-flex items-center gap-1.5"><span class="h-3.5 w-3.5 rounded-sm bg-slate-400"></span>Dolu / kapalı</span>
                    </div>

                    <div class="lot-floor mt-4">
                        <div class="lot-rows" :style="planStyle()">
                            <template x-for="s in positioned()" :key="s.id">
                                <button type="button" class="bay" :class="spotClass(s)" :style="spotStyle(s)" :disabled="!s.available" :aria-label="'Park yeri ' + s.code + (s.available ? ', müsait' : ', dolu')" @click="pick(s)" x-text="s.code"></button>
                            </template>
                        </div>

                        <div class="mt-3 flex flex-wrap gap-2" x-show="unpositioned().length > 0" x-cloak>
                            <template x-for="s in unpositioned()" :key="s.id">
                                <button type="button" class="plan-spot !w-auto px-3" :class="spotClass(s)" :disabled="!s.available" @click="pick(s)" x-text="s.code"></button>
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
                <div class="card p-6">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <h2 class="text-lg font-semibold">Rezervasyonu onaylayın</h2>
                            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Yer sizin için geçici olarak ayrıldı. Süre dolmadan onaylayın.</p>
                        </div>
                        <span class="badge" :class="remaining > 60 ? 'badge-blue' : 'badge-amber'" x-text="remaining > 0 ? 'Kalan süre ' + remainingText() : 'Süre doldu'"></span>
                    </div>

                    <dl class="mt-5 grid gap-4 text-sm sm:grid-cols-2">
                        <div><dt class="text-xs text-slate-500 dark:text-slate-400">Otopark</dt><dd class="font-medium" x-text="lot.name"></dd></div>
                        <div><dt class="text-xs text-slate-500 dark:text-slate-400">Park yeri</dt><dd class="font-medium" x-text="hold.parking_spot ? hold.parking_spot.code : ''"></dd></div>
                        <div><dt class="text-xs text-slate-500 dark:text-slate-400">Zaman</dt><dd class="font-medium" x-text="summaryTime()"></dd></div>
                        <div><dt class="text-xs text-slate-500 dark:text-slate-400">Araç</dt><dd><span class="plate" x-text="plate(hold.vehicle.plate)"></span></dd></div>
                        <div class="sm:col-span-2"><dt class="text-xs text-slate-500 dark:text-slate-400">Tahmini ücret</dt><dd class="font-medium" x-text="hold.estimated_fee ? hold.estimated_fee.formatted + ' (bağlayıcı değil; gerçek ücret giriş ve çıkış saatine göre hesaplanır)' : 'Bu otopark için tarife tanımlı değil'"></dd></div>
                    </dl>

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
                <div class="card mx-auto max-w-md p-6 text-center">
                    <span class="stat-icon stat-teal mx-auto !h-12 !w-12"><x-icon name="calendar" size="h-6 w-6" /></span>
                    <h2 class="mt-3 text-lg font-semibold">Rezervasyonunuz onaylandı</h2>
                    <p class="mt-1 text-sm text-slate-500 dark:text-slate-400" x-text="(done.parking_lot ? done.parking_lot.name : '') + (done.parking_spot ? ' · ' + done.parking_spot.code : '') + ' · ' + when(done.starts_at)"></p>

                    <img x-show="qrImage" :src="qrImage" alt="Rezervasyon QR kodu" class="mx-auto mt-5 h-60 w-60 rounded-lg border border-slate-200">
                    <p class="mt-3 text-xs text-slate-500 dark:text-slate-400">Girişte bu kodu görevliye okutun. Kodu daha sonra “Rezervasyonlarım”dan da açabilirsiniz.</p>

                    <div class="mt-5 flex justify-center gap-2">
                        <a href="{{ route('customer.reservations') }}" class="btn btn-primary">Rezervasyonlarım</a>
                        <a href="{{ route('customer.reservations.new') }}" class="btn btn-secondary">Yeni rezervasyon</a>
                    </div>
                </div>
            </template>
        </section>
    </div>
@endsection
