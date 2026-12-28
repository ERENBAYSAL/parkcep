{{-- Müşteri gösterge paneli (dashboard.blade.php içinden dahil edilir; $user ve $first oradan gelir). --}}
<div class="mx-auto max-w-6xl space-y-6" x-data="customerDashboard()">
    @if ($user->email_verified_at === null)
        <div class="alert-warning flex flex-wrap items-center justify-between gap-2" x-data="verifyBanner()">
            <span x-show="!sent">E-posta adresiniz henüz doğrulanmamış. Rezervasyon yapabilmek için e-postanızdaki doğrulama bağlantısını açın.</span>
            <span x-show="sent" x-cloak>Doğrulama bağlantısı yeniden gönderildi. E-postanızı kontrol edin.</span>
            <button type="button" class="link text-sm" x-show="!sent" :disabled="busy" @click="resend()" x-text="busy ? 'Gönderiliyor…' : 'Bağlantıyı yeniden gönder'"></button>
            <span x-show="error" x-cloak class="field-error w-full" x-text="error"></span>
        </div>
    @endif

    {{-- Şu anki veya sıradaki park; yoksa boş yer ve davet. --}}
    <section class="stage p-6 sm:p-9">
        <div class="grid items-center gap-8 md:grid-cols-[minmax(0,1fr)_auto]">
            <div class="min-w-0" x-data="liveClock()">
                <p class="text-lg text-chalk"><span x-text="greeting()"></span>, {{ $first }}</p>

                <template x-if="current">
                    <div>
                        <p class="mt-5 text-chalk" x-text="current.status === 'in_progress' ? 'Şu an park halinde' : 'Sıradaki rezervasyonunuz'"></p>
                        <p class="stage-code" x-text="current.parking_spot ? current.parking_spot.code : ''"></p>
                        <p class="font-display text-2xl font-semibold text-paint" x-text="timeLeft(current)"></p>
                        <div class="mt-5 flex flex-wrap items-center gap-x-5 gap-y-2">
                            <span class="plate plate-lg" x-text="plate(current.vehicle.plate)"></span>
                            <span><b class="font-display text-xl font-semibold" x-text="current.parking_lot ? current.parking_lot.name : ''"></b><span class="block text-sm text-chalk" x-text="when(current.starts_at) + ' – ' + clock(current.ends_at)"></span></span>
                        </div>
                    </div>
                </template>

                <template x-if="!loading && !current">
                    <div>
                        <p class="mt-5 font-display text-5xl font-bold leading-none sm:text-6xl">Yeriniz sizi beklesin.</p>
                        <p class="mt-4 max-w-md text-chalk">Otoparkı, saati ve yerinizi şimdi seçin; gittiğinizde yeriniz hazır olsun.</p>
                    </div>
                </template>

                <div class="mt-7 flex flex-wrap gap-2.5">
                    <a href="{{ route('customer.reservations.new') }}" class="stage-action"><x-icon name="plus" size="h-5 w-5" /> Yeni rezervasyon</a>
                    <a href="{{ route('customer.reservations') }}" class="stage-action"><x-icon name="calendar" size="h-5 w-5" /> Rezervasyonlarım</a>
                </div>
            </div>

            <div class="stage-bay" :class="current && 'is-taken'">
                <template x-if="current"><x-car class="car-arrives" x-bind:style="'--car:' + paint(current.vehicle.color)" /></template>
                <span x-show="!current" class="font-display text-8xl font-bold text-paint/30" aria-hidden="true">P</span>
            </div>
        </div>
    </section>

    <div x-show="error" x-cloak class="alert-error" role="alert" x-text="error"></div>

    <div class="grid items-start gap-6 lg:grid-cols-3">
        <section class="lg:col-span-2">
            <div class="flex items-baseline justify-between px-1">
                <h2 class="font-semibold">Yaklaşan rezervasyonlarım</h2>
                <a href="{{ route('customer.reservations') }}" class="link">Tümü</a>
            </div>

            <div class="mt-3 grid gap-3">
                <template x-for="r in upcoming.slice(0, 4)" :key="r.id">
                    <a href="{{ route('customer.reservations') }}" class="stub card-hover">
                        <span class="stub-date"><b x-text="day(r.starts_at)"></b><span x-text="month(r.starts_at)"></span></span>
                        <span class="flex min-w-0 flex-1 flex-wrap items-center justify-between gap-3 px-5 py-4">
                            <span class="min-w-0">
                                <b class="block font-display text-xl font-semibold" x-text="r.parking_lot ? r.parking_lot.name : ''"></b>
                                <span class="text-slate-500 dark:text-slate-400" x-text="clock(r.starts_at) + ' – ' + clock(r.ends_at) + (r.parking_spot ? ', yer ' + r.parking_spot.code : '')"></span>
                            </span>
                            <span class="flex items-center gap-3"><span class="plate" x-text="plate(r.vehicle.plate)"></span><span class="badge" :class="statusOf(r.status).cls" x-text="statusOf(r.status).label"></span></span>
                        </span>
                    </a>
                </template>
                <div x-show="!loading && upcoming.length === 0" x-cloak class="card"><x-empty-state text="Yaklaşan rezervasyonunuz yok." :small="true" /></div>
            </div>
        </section>

        <div class="space-y-6">
            <section>
                <div class="flex items-baseline justify-between px-1">
                    <h2 class="font-semibold">Araçlarım</h2>
                    <a href="{{ route('customer.vehicles') }}" class="link">Yönet</a>
                </div>
                <div class="card mt-3 divide-y divide-slate-100 px-5 dark:divide-slate-800">
                    <template x-for="v in vehicles" :key="v.id">
                        <div class="flex items-center gap-4 py-3.5">
                            <x-car class="h-16 w-auto shrink-0" x-bind:style="'--car:' + paint(v.color)" />
                            <span class="min-w-0"><span class="plate" x-text="plate(v.plate)"></span><span class="mt-1 block truncate text-sm text-slate-500 dark:text-slate-400" x-text="vehicleLine(v) || 'Marka / model girilmemiş'"></span></span>
                        </div>
                    </template>
                    <p x-show="!loading && vehicles.length === 0" x-cloak class="py-5 text-sm text-slate-500 dark:text-slate-400">Henüz araç eklemediniz. <a href="{{ route('customer.vehicles') }}" class="link">Araç ekleyin</a>.</p>
                </div>
            </section>

            <section x-show="subscriptions.length > 0" x-cloak>
                <div class="flex items-baseline justify-between px-1">
                    <h2 class="font-semibold">Aktif aboneliklerim</h2>
                    <a href="{{ route('customer.subscriptions') }}" class="link">Tümü</a>
                </div>
                <div class="card mt-3 divide-y divide-slate-100 px-5 dark:divide-slate-800">
                    <template x-for="s in subscriptions" :key="s.id">
                        <div class="py-3.5">
                            <p class="font-display text-lg font-semibold" x-text="s.parking_lot ? s.parking_lot.name : ''"></p>
                            <p class="mt-1 flex flex-wrap items-center gap-2 text-sm text-slate-500 dark:text-slate-400"><span class="plate" x-text="plate(s.plate)"></span> <span x-text="periodLabel(s.period) + ', bitiş ' + when(s.ends_at)"></span></p>
                        </div>
                    </template>
                </div>
            </section>
        </div>
    </div>
</div>
