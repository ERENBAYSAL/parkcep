@extends('layouts.app')

@section('title', 'Gösterge Paneli')
@section('heading', 'Gösterge Paneli')

@section('content')
    @php
        $user = auth()->user();
        $first = explode(' ', trim($user->name))[0];
        $perm = \App\Enums\StaffPermission::class;
        $canGate = $user->hasStaffPermission($perm::VehicleEntryExit) || $user->hasStaffPermission($perm::RecordPayment);
    @endphp

    @if ($user->isPlatformAdmin())
        <div class="mx-auto max-w-6xl space-y-6" x-data="platformOverview()">
            <section class="hero-band p-6 sm:p-8">
                <div x-data="liveClock()" class="relative z-10 flex flex-wrap items-end justify-between gap-6">
                    <div>
                        <h2 class="text-3xl font-semibold sm:text-4xl"><span x-text="greeting()"></span>, {{ $user->name === 'Platform Yöneticisi' ? $user->name : $first }}</h2>
                        <p class="mt-2 max-w-xl text-sm text-slate-300">Platformdaki işletmeleri, hesap güvenliğini ve gelen geri bildirimleri buradan yönetirsiniz.</p>
                        <div class="mt-5 flex flex-wrap gap-2">
                            <a href="{{ route('platform.applications') }}" class="hero-action"><x-icon name="inbox" size="h-4 w-4" /> Başvurular</a>
                            <a href="{{ route('platform.businesses') }}" class="hero-action"><x-icon name="building" size="h-4 w-4" /> İşletmeler</a>
                            <a href="{{ route('platform.feedback') }}" class="hero-action"><x-icon name="chat" size="h-4 w-4" /> Geri bildirimler</a>
                            <a href="{{ route('platform.activity') }}" class="hero-action"><x-icon name="clock" size="h-4 w-4" /> Etkinlik</a>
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
                        <span class="stat-label">İşletme</span>
                        <span class="stat-icon"><x-icon name="building" /></span>
                    </div>
                    <p class="stat-value" x-count="total"></p>
                    <p class="stat-note" x-text="ov ? ov.businesses.active + ' aktif · ' + ov.businesses.disabled + ' devre dışı' + (ov.businesses.pending ? ' · ' + ov.businesses.pending + ' onay bekliyor' : '') : ''"></p>
                </section>

                <section class="stat-card">
                    <div class="stat-head">
                        <span class="stat-label">Hesap</span>
                        <span class="stat-icon"><x-icon name="users" /></span>
                    </div>
                    <p class="stat-value" x-count="ov ? ov.accounts.business_admins + ov.accounts.staff + ov.accounts.customers : null"></p>
                    <p class="stat-note" x-text="ov ? ov.accounts.business_admins + ' yönetici · ' + ov.accounts.staff + ' personel · ' + ov.accounts.customers + ' müşteri' : ''"></p>
                </section>

                <section class="stat-card">
                    <div class="stat-head">
                        <span class="stat-label">Park yeri</span>
                        <span class="stat-icon"><x-icon name="parking" /></span>
                    </div>
                    <p class="stat-value" x-count="ov ? ov.facilities.spots : null"></p>
                    <p class="stat-note" x-text="ov ? ov.facilities.lots + ' otopark' : ''"></p>
                </section>

                <section class="stat-card">
                    <div class="stat-head">
                        <span class="stat-label">Açık geri bildirim</span>
                        <span class="stat-icon"><x-icon name="chat" /></span>
                    </div>
                    <p class="stat-value" x-count="ov ? ov.feedback.new + ov.feedback.in_progress : null"></p>
                    <p class="stat-note" x-text="ov ? ov.feedback.new + ' yeni · ' + ov.feedback.in_progress + ' inceleniyor' : ''"></p>
                </section>
            </div>

            <div class="grid gap-4 lg:grid-cols-3">
                {{-- Dikkat gerektirenler --}}
                <section class="card p-5">
                    <h2 class="font-semibold">Dikkat gerektirenler</h2>
                    <ul class="mt-4 space-y-3 text-sm">
                        <li class="flex items-center justify-between gap-3">
                            <a href="{{ route('platform.applications') }}" class="link">Onay bekleyen işletme başvurusu</a>
                            <span class="badge" :class="ov && ov.businesses.pending > 0 ? 'badge-amber' : 'badge-green'" x-text="ov ? ov.businesses.pending : '—'"></span>
                        </li>
                        <li class="flex items-center justify-between gap-3">
                            <span>İki aşamalı doğrulaması olmayan yönetici</span>
                            <span class="badge" :class="ov && ov.accounts.admins_without_two_factor > 0 ? 'badge-amber' : 'badge-green'" x-text="ov ? ov.accounts.admins_without_two_factor : '—'"></span>
                        </li>
                        <li class="flex items-center justify-between gap-3">
                            <span>Aktivasyon bekleyen yönetici</span>
                            <span class="badge" :class="ov && ov.accounts.pending_activations > 0 ? 'badge-amber' : 'badge-green'" x-text="ov ? ov.accounts.pending_activations : '—'"></span>
                        </li>
                        <li class="flex items-center justify-between gap-3">
                            <span>Yüksek öncelikli açık geri bildirim</span>
                            <span class="badge" :class="ov && ov.feedback.high_priority_open > 0 ? 'badge-red' : 'badge-green'" x-text="ov ? ov.feedback.high_priority_open : '—'"></span>
                        </li>
                        <li class="flex items-center justify-between gap-3">
                            <span>Son 30 günde eklenen işletme</span>
                            <span class="badge badge-blue" x-text="ov ? ov.businesses.new_30d : '—'"></span>
                        </li>
                    </ul>
                    <p class="mt-4 text-xs text-slate-500 dark:text-slate-400">Yöneticilerin erişimi (2FA sıfırlama, aktivasyon kodu) <a href="{{ route('platform.businesses') }}" class="link">İşletmeler</a> sayfasındaki “Yöneticiler” bölümünden düzeltilir.</p>
                </section>

                {{-- Son geri bildirimler --}}
                <section class="card overflow-hidden lg:col-span-2">
                    <div class="flex items-center justify-between px-5 py-4">
                        <h2 class="font-semibold">Açık geri bildirimler</h2>
                        <a href="{{ route('platform.feedback') }}" class="link text-sm">Tümü</a>
                    </div>

                    <ul class="divide-y divide-slate-100 dark:divide-slate-800">
                        <template x-for="t in feedback" :key="t.id">
                            <li class="flex flex-wrap items-center justify-between gap-2 px-5 py-3 text-sm">
                                <span class="min-w-0">
                                    <span class="badge mr-2" :class="typeOf(t.type).cls" x-text="typeOf(t.type).label"></span>
                                    <span class="font-medium" x-text="t.subject"></span>
                                    <span class="block text-xs text-slate-500 dark:text-slate-400" x-text="t.submitter_name + ' · ' + t.submitter_title + (t.business ? ' · ' + t.business.name : '')"></span>
                                </span>
                                <span class="text-xs text-slate-500 dark:text-slate-400" x-text="when(t.last_activity_at)"></span>
                            </li>
                        </template>
                    </ul>
                    <div x-show="!loading && feedback.length === 0" x-cloak><x-empty-state text="Açık geri bildirim yok." :small="true" /></div>
                </section>
            </div>

            {{-- Son platform etkinliği --}}
            <section class="card overflow-hidden">
                <div class="flex items-center justify-between px-5 py-4">
                    <h2 class="font-semibold">Son platform etkinliği</h2>
                    <a href="{{ route('platform.activity') }}" class="link text-sm">Tümü</a>
                </div>
                <ul class="divide-y divide-slate-100 dark:divide-slate-800">
                    <template x-for="a in activity" :key="a.id">
                        <li class="flex flex-wrap items-center justify-between gap-2 px-5 py-3 text-sm">
                            <span><span class="font-medium" x-text="actionLabel(a.action)"></span><span class="text-slate-500 dark:text-slate-400" x-text="(a.business ? ' · ' + a.business : '') + (a.actor ? ' · ' + a.actor : '')"></span></span>
                            <span class="text-xs text-slate-500 dark:text-slate-400" x-text="when(a.created_at)"></span>
                        </li>
                    </template>
                </ul>
                <div x-show="!loading && activity.length === 0" x-cloak><x-empty-state text="Henüz platform etkinliği yok." :small="true" /></div>
            </section>
        </div>
    @elseif ($user->isCustomer())
        @include('customer.dashboard')
    @else
        <div class="mx-auto max-w-6xl space-y-6" x-data="businessDashboard()">
            {{-- Karşılama bandı: selamlama, tarih ve saat --}}
            <section class="hero-band p-6 sm:p-8">
                <div x-data="liveClock()" class="relative z-10 flex flex-wrap items-end justify-between gap-6">
                    <div>
                        <h2 class="text-3xl font-semibold sm:text-4xl"><span x-text="greeting()"></span>, {{ $first }}</h2>
                        <p class="mt-2 text-sm text-slate-300">{{ $user->business?->name }}</p>

                        <div class="mt-5 flex flex-wrap gap-2">
                            @if ($canGate)
                                <a href="{{ route('gate.index') }}" class="hero-action"><x-icon name="gate" size="h-4 w-4" /> Giriş-Çıkış</a>
                            @endif
                            <a href="{{ route('reservations.index') }}" class="hero-action"><x-icon name="calendar" size="h-4 w-4" /> Rezervasyonlar</a>
                            <a href="{{ route('parking-lots.index') }}" class="hero-action"><x-icon name="parking" size="h-4 w-4" /> Otoparklar</a>
                        </div>
                    </div>

                    <div class="text-left sm:text-right">
                        <p class="clock-time"><span x-text="time()"></span><span class="clock-sec" x-text="':' + seconds()"></span></p>
                        <p class="clock-date" x-text="date()"></p>
                    </div>
                </div>
            </section>

            <div x-show="error" x-cloak class="alert-error" role="alert" x-text="error"></div>

            <div x-show="!loading && allowed.length === 0 && !error" x-cloak class="card p-8 text-center text-sm text-slate-500 dark:text-slate-400">
                Bu hesabın görüntüleyebileceği bir gösterge verisi yok. Menüden diğer sayfalara geçebilirsiniz.
            </div>

            {{-- Özet kartları --}}
            <div class="stat-strip" x-show="allowed.length > 0">
                <section class="stat-card" x-show="can('occupancy')">
                    <div class="stat-head">
                        <span class="stat-label">İçerideki araç</span>
                        <span class="stat-icon"><x-icon name="car" /></span>
                    </div>
                    <p class="stat-value" x-count="occupancy ? occupancy.occupied : null"></p>
                    <p class="stat-note">Şu an otoparkta</p>
                </section>

                <section class="stat-card" x-show="can('entries-exits')">
                    <div class="stat-head">
                        <span class="stat-label">Bugünkü giriş</span>
                        <span class="stat-icon"><x-icon name="gate" /></span>
                    </div>
                    <p class="stat-value" x-count="entries ? entries.total : null"></p>
                    <p class="stat-note">Bugün giriş yapan araç</p>
                </section>

                <section class="stat-card" x-show="can('reservations')">
                    <div class="stat-head">
                        <span class="stat-label">Bugünkü rezervasyon</span>
                        <span class="stat-icon"><x-icon name="calendar" /></span>
                    </div>
                    <p class="stat-value" x-count="reservations ? reservations.total : null"></p>
                    <p class="stat-note" x-text="reservations ? reservations.confirmed + ' onaylı · ' + reservations.completed + ' tamamlandı' : ''"></p>
                </section>

                <section class="stat-card" x-show="can('revenue')">
                    <div class="stat-head">
                        <span class="stat-label">Gelir</span>
                        <span class="stat-icon"><x-icon name="cash" /></span>
                    </div>
                    <p class="stat-value stat-money" x-count.money="revenue"></p>
                    <p class="stat-note">Bugün</p>
                </section>
            </div>

            <div x-show="expiring > 0" x-cloak class="alert-warning flex items-center gap-2">
                <x-icon name="alert" size="h-4 w-4" />
                <span x-text="expiring + ' aboneliğin süresi 3 gün içinde doluyor.'"></span>
            </div>

            <div class="grid gap-4 lg:grid-cols-3">
                {{-- Kapasite --}}
                <section class="card p-5" :class="can('revenue') ? 'lg:col-span-2' : 'lg:col-span-3'" x-show="can('occupancy')">
                    <div class="flex items-baseline justify-between gap-3">
                        <h2 class="font-semibold">Kapasite</h2>
                        <span class="text-xs text-slate-500 dark:text-slate-400" x-text="occupancy ? 'Toplam ' + occupancy.usable + ' kullanılabilir park yeri' : ''"></span>
                    </div>

                    <div class="mt-5 flex flex-col items-center gap-6 sm:flex-row">
                        <div class="relative h-36 w-36 shrink-0">
                            <svg viewBox="0 0 100 100" class="h-full w-full -rotate-90">
                                <circle class="ring-track" cx="50" cy="50" r="42" />
                                <circle class="ring-value" cx="50" cy="50" r="42" pathLength="100" :style="{ strokeDasharray: ((rate ?? 0) + ' 100') }" />
                            </svg>
                            <div class="absolute inset-0 flex flex-col items-center justify-center">
                                <span class="text-2xl font-bold" x-count.percent="rate"></span>
                                <span class="text-xs text-slate-500 dark:text-slate-400">dolu</span>
                            </div>
                        </div>

                        <div class="w-full min-w-0 flex-1">
                            <div class="flex h-2.5 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800">
                                <div class="progress-seg bg-rose-500" :style="{ width: pct('occupied') + '%' }"></div>
                                <div class="progress-seg bg-amber-400" :style="{ width: pct('reserved') + '%' }"></div>
                                <div class="progress-seg bg-emerald-500" :style="{ width: pct('available') + '%' }"></div>
                                <div class="progress-seg bg-slate-400" :style="{ width: pct('out_of_service') + '%' }"></div>
                            </div>

                            <div class="mt-3 flex flex-wrap gap-x-5 gap-y-1 text-xs text-slate-600 dark:text-slate-300">
                                <span class="inline-flex items-center gap-1.5"><span class="h-2 w-2 rounded-full bg-rose-500"></span>Dolu <b x-text="occupancy ? occupancy.occupied : '—'"></b></span>
                                <span class="inline-flex items-center gap-1.5"><span class="h-2 w-2 rounded-full bg-amber-400"></span>Rezerve <b x-text="occupancy ? occupancy.reserved : '—'"></b></span>
                                <span class="inline-flex items-center gap-1.5"><span class="h-2 w-2 rounded-full bg-emerald-500"></span>Boş <b x-text="occupancy ? occupancy.available : '—'"></b></span>
                                <span class="inline-flex items-center gap-1.5"><span class="h-2 w-2 rounded-full bg-slate-400"></span>Hizmet dışı <b x-text="occupancy ? occupancy.out_of_service : '—'"></b></span>
                            </div>

                            <div class="mt-4 divide-y divide-slate-100 dark:divide-slate-800">
                                <template x-for="lot in lots" :key="lot.lot">
                                    <div class="py-2.5">
                                        <div class="flex items-center justify-between gap-3 text-sm">
                                            <span class="truncate font-medium" x-text="lot.lot"></span>
                                            <span class="shrink-0 text-xs text-slate-500 dark:text-slate-400" x-text="lot.occupied + ' dolu · ' + lot.reserved + ' rezerve · ' + lot.available + ' boş'"></span>
                                        </div>
                                        <div class="mt-1.5 flex h-1.5 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800">
                                            <div class="progress-seg bg-rose-500" :style="{ width: lotPct(lot, 'occupied') + '%' }"></div>
                                            <div class="progress-seg bg-amber-400" :style="{ width: lotPct(lot, 'reserved') + '%' }"></div>
                                            <div class="progress-seg bg-emerald-500" :style="{ width: lotPct(lot, 'available') + '%' }"></div>
                                            <div class="progress-seg bg-slate-400" :style="{ width: lotPct(lot, 'out_of_service') + '%' }"></div>
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </div>
                </section>

                {{-- Son 7 gün gelir --}}
                <section class="card p-5" x-show="can('revenue')">
                    <div class="flex items-baseline justify-between gap-3">
                        <h2 class="font-semibold">Son 7 gün gelir</h2>
                        <span class="text-sm font-semibold" x-text="week.length ? money(weekTotal()) : ''"></span>
                    </div>

                    <div class="mt-6 flex h-44 items-end gap-2.5 border-b border-slate-200 dark:border-slate-800">
                        <template x-for="(day, i) in week" :key="day.date">
                            <div class="flex h-full flex-1 flex-col items-center justify-end" :title="day.label + ': ' + money(day.total)">
                                <div class="bar-grow w-full rounded-t" :style="{ height: barHeight(day) + '%', animationDelay: (i * 60) + 'ms' }"></div>
                            </div>
                        </template>
                    </div>

                    <div class="mt-2 flex gap-2.5">
                        <template x-for="day in week" :key="'l' + day.date">
                            <span class="flex-1 text-center text-xs text-slate-500 dark:text-slate-400" x-text="day.label"></span>
                        </template>
                    </div>

                    <p x-show="week.length && weekTotal() === 0" x-cloak class="mt-4 text-center text-xs text-slate-500 dark:text-slate-400">Son 7 günde gelir kaydı yok.</p>
                </section>
            </div>

            {{-- Bugünkü rezervasyonlar --}}
            <section class="card overflow-hidden" x-show="can('reservations')">
                <div class="flex items-center justify-between px-5 py-4">
                    <h2 class="font-semibold">Bugünkü rezervasyonlar</h2>
                    <span class="text-xs text-slate-500 dark:text-slate-400" x-text="reservations ? reservations.total + ' kayıt' : ''"></span>
                </div>

                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead class="bg-slate-50 text-left text-xs text-slate-500 dark:bg-slate-900/60 dark:text-slate-400">
                            <tr>
                                <th scope="col" class="px-5 py-2.5 font-medium">Saat</th>
                                <th scope="col" class="px-5 py-2.5 font-medium">Plaka</th>
                                <th scope="col" class="px-5 py-2.5 font-medium">Müşteri</th>
                                <th scope="col" class="px-5 py-2.5 font-medium">Otopark / Yer</th>
                                <th scope="col" class="px-5 py-2.5 font-medium">Durum</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            <template x-for="(r, i) in rows" :key="i">
                                <tr>
                                    <td class="whitespace-nowrap px-5 py-3 font-medium" x-text="clock(r.starts_at) + ' – ' + clock(r.ends_at)"></td>
                                    <td class="whitespace-nowrap px-5 py-3"><span class="plate" x-text="plate(r.plate)"></span></td>
                                    <td class="px-5 py-3" x-text="r.customer"></td>
                                    <td class="px-5 py-3 text-slate-500 dark:text-slate-400" x-text="r.lot + ' · ' + r.spot"></td>
                                    <td class="px-5 py-3"><span class="badge" :class="statusOf(r.status).cls" x-text="statusOf(r.status).label"></span></td>
                                </tr>
                            </template>
                            <template x-if="!loading && rows.length === 0">
                                <tr><td colspan="5"><x-empty-state text="Bugün için rezervasyon yok." /></td></tr>
                            </template>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    @endif
@endsection
