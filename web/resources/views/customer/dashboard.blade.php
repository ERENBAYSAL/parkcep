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

    <section class="hero-band has-photo p-6 sm:p-8" style="--hero-photo: url('{{ asset('images/garage.jpg') }}')">
        <div x-data="liveClock()" class="relative z-10 flex flex-wrap items-end justify-between gap-6">
            <div>
                <h2 class="text-3xl font-semibold sm:text-4xl"><span x-text="greeting()"></span>, {{ $first }}</h2>
                <p class="mt-2 text-sm text-slate-300">Araçlarınızı, rezervasyonlarınızı ve aboneliklerinizi buradan yönetin.</p>

                <div class="mt-5 flex flex-wrap gap-2">
                    <a href="{{ route('customer.reservations.new') }}" class="hero-action"><x-icon name="plus" size="h-4 w-4" /> Yeni rezervasyon</a>
                    <a href="{{ route('customer.vehicles') }}" class="hero-action"><x-icon name="car" size="h-4 w-4" /> Araçlarım</a>
                    <a href="{{ route('customer.subscriptions') }}" class="hero-action"><x-icon name="ticket" size="h-4 w-4" /> Aboneliklerim</a>
                    <a href="{{ route('notifications.index') }}" class="hero-action"><x-icon name="bell" size="h-4 w-4" /> Bildirimler</a>
                </div>
            </div>

            <div class="text-left sm:text-right">
                <p class="clock-time"><span x-text="time()"></span><span class="clock-sec" x-text="':' + seconds()"></span></p>
                <p class="clock-date" x-text="date()"></p>
            </div>
        </div>
    </section>

    <div x-show="error" x-cloak class="alert-error" role="alert" x-text="error"></div>

    <div class="stat-strip">
        <section class="stat-card">
            <div class="stat-head">
                <span class="stat-label">Kayıtlı araç</span>
                <span class="stat-icon"><x-icon name="car" /></span>
            </div>
            <p class="stat-value" x-count="loading ? null : vehicles.length"></p>
            <p class="stat-note">Hesabınızdaki araçlar</p>
        </section>

        <section class="stat-card">
            <div class="stat-head">
                <span class="stat-label">Yaklaşan rezervasyon</span>
                <span class="stat-icon"><x-icon name="calendar" /></span>
            </div>
            <p class="stat-value" x-count="loading ? null : upcoming.length"></p>
            <p class="stat-note">Onaylı ve henüz bitmemiş</p>
        </section>

        <section class="stat-card">
            <div class="stat-head">
                <span class="stat-label">Aktif abonelik</span>
                <span class="stat-icon"><x-icon name="ticket" /></span>
            </div>
            <p class="stat-value" x-count="loading ? null : subscriptionTotal"></p>
            <p class="stat-note">Şu an geçerli</p>
        </section>

        <section class="stat-card">
            <div class="stat-head">
                <span class="stat-label">Şu an park halinde</span>
                <span class="stat-icon"><x-icon name="parking" /></span>
            </div>
            <p class="stat-value" x-count="loading ? null : inside.length"></p>
            <p class="stat-note">Rezervasyonla içeride</p>
        </section>
    </div>

    <div class="grid gap-4 lg:grid-cols-3">
        <section class="card overflow-hidden lg:col-span-2">
            <div class="flex items-center justify-between px-5 py-4">
                <h2 class="font-semibold">Yaklaşan rezervasyonlarım</h2>
                <a href="{{ route('customer.reservations') }}" class="link text-sm">Tümü</a>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-slate-50 text-left text-xs text-slate-500 dark:bg-slate-900/60 dark:text-slate-400">
                        <tr>
                            <th scope="col" class="px-5 py-2.5 font-medium">Zaman</th>
                            <th scope="col" class="px-5 py-2.5 font-medium">Plaka</th>
                            <th scope="col" class="px-5 py-2.5 font-medium">Otopark / Yer</th>
                            <th scope="col" class="px-5 py-2.5 font-medium">Durum</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        <template x-for="r in upcoming" :key="r.id">
                            <tr>
                                <td class="whitespace-nowrap px-5 py-3 font-medium" x-text="when(r.starts_at) + ' – ' + clock(r.ends_at)"></td>
                                <td class="whitespace-nowrap px-5 py-3"><span class="plate" x-text="plate(r.vehicle.plate)"></span></td>
                                <td class="px-5 py-3 text-slate-500 dark:text-slate-400" x-text="(r.parking_lot ? r.parking_lot.name : '') + (r.parking_spot ? ' · ' + r.parking_spot.code : '')"></td>
                                <td class="px-5 py-3"><span class="badge" :class="statusOf(r.status).cls" x-text="statusOf(r.status).label"></span></td>
                            </tr>
                        </template>
                        <template x-if="!loading && upcoming.length === 0">
                            <tr><td colspan="4"><x-empty-state text="Yaklaşan rezervasyonunuz yok." /></td></tr>
                        </template>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="card p-5">
            <div class="flex items-center justify-between">
                <h2 class="font-semibold">Araçlarım</h2>
                <a href="{{ route('customer.vehicles') }}" class="link text-sm">Yönet</a>
            </div>

            <ul class="mt-4 divide-y divide-slate-100 dark:divide-slate-800">
                <template x-for="v in vehicles" :key="v.id">
                    <li class="py-2.5">
                        <p><span class="plate" x-text="plate(v.plate)"></span></p>
                        <p class="text-xs text-slate-500 dark:text-slate-400" x-text="vehicleLine(v) || 'Marka / model girilmemiş'"></p>
                    </li>
                </template>
            </ul>

            <p x-show="!loading && vehicles.length === 0" x-cloak class="mt-4 text-sm text-slate-500 dark:text-slate-400">Henüz araç eklemediniz. <a href="{{ route('customer.vehicles') }}" class="link">Araç ekleyin</a>.</p>
        </section>
    </div>

    <section class="card p-5" x-show="subscriptions.length > 0" x-cloak>
        <div class="flex items-center justify-between">
            <h2 class="font-semibold">Aktif aboneliklerim</h2>
            <a href="{{ route('customer.subscriptions') }}" class="link text-sm">Tümü</a>
        </div>

        <ul class="mt-3 divide-y divide-slate-100 dark:divide-slate-800">
            <template x-for="s in subscriptions" :key="s.id">
                <li class="flex flex-wrap items-center justify-between gap-2 py-2.5 text-sm">
                    <span><span class="plate" x-text="plate(s.plate)"></span> · <span x-text="s.parking_lot ? s.parking_lot.name : ''"></span></span>
                    <span class="text-xs text-slate-500 dark:text-slate-400" x-text="periodLabel(s.period) + ' · bitiş ' + when(s.ends_at)"></span>
                </li>
            </template>
        </ul>
    </section>
</div>
