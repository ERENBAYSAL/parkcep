@php
    $user = auth()->user();
    $perm = \App\Enums\StaffPermission::class;

    $groups = [[
        'title' => 'Genel',
        'items' => [
            ['route' => 'dashboard', 'match' => 'dashboard', 'label' => 'Gösterge Paneli', 'icon' => 'dashboard'],
            ['route' => 'notifications.index', 'match' => 'notifications.*', 'label' => 'Bildirimler', 'icon' => 'bell'],

        ],
    ]];

    if ($user->isPlatformAdmin()) {
        $groups[] = ['title' => 'Platform', 'items' => [
            ['route' => 'platform.applications', 'match' => 'platform.applications', 'label' => 'Başvurular', 'icon' => 'inbox', 'badge' => 'platform-applications'],
            ['route' => 'platform.businesses', 'match' => 'platform.businesses', 'label' => 'İşletmeler', 'icon' => 'building'],
            ['route' => 'platform.feedback', 'match' => 'platform.feedback', 'label' => 'Geri Bildirimler', 'icon' => 'chat', 'badge' => 'platform-feedback'],
            ['route' => 'platform.activity', 'match' => 'platform.activity', 'label' => 'Etkinlik', 'icon' => 'clock'],
            ['route' => 'platform.system-log', 'match' => 'platform.system-log', 'label' => 'Sistem Günlüğü', 'icon' => 'alert'],
        ]];
    }

    if ($user->role->isBusinessScoped()) {
        $canEntry = $user->hasStaffPermission($perm::VehicleEntryExit);
        $canGate = $canEntry || $user->hasStaffPermission($perm::RecordPayment);
        $canReports = $canEntry || $user->hasStaffPermission($perm::ViewRevenueReports);

        $operations = [];

        if ($canGate) {
            $operations[] = ['route' => 'gate.index', 'match' => 'gate.*', 'label' => 'Giriş-Çıkış', 'icon' => 'gate'];
        }

        $operations[] = ['route' => 'reservations.index', 'match' => 'reservations.*', 'label' => 'Rezervasyonlar', 'icon' => 'calendar'];
        $groups[] = ['title' => 'Operasyon', 'items' => $operations];

        $management = [
            ['route' => 'parking-lots.index', 'match' => 'parking-lots.*', 'label' => 'Otoparklar', 'icon' => 'parking'],
            ['route' => 'tariffs.index', 'match' => 'tariffs.*', 'label' => 'Tarifeler', 'icon' => 'tag'],
        ];

        if ($user->isBusinessAdmin()) {
            $management[] = ['route' => 'subscriptions.index', 'match' => 'subscriptions.*', 'label' => 'Abonelikler', 'icon' => 'ticket'];
            $management[] = ['route' => 'campaigns.index', 'match' => 'campaigns.*', 'label' => 'Kampanyalar', 'icon' => 'percent'];
            $management[] = ['route' => 'blocked-plates.index', 'match' => 'blocked-plates.*', 'label' => 'İstenmeyen Plakalar', 'icon' => 'ban'];
            $management[] = ['route' => 'closures.index', 'match' => 'closures.*', 'label' => 'Saatler ve Kapanışlar', 'icon' => 'lock'];
            $management[] = ['route' => 'staff.index', 'match' => 'staff.*', 'label' => 'Personel', 'icon' => 'users'];
        }

        $groups[] = ['title' => 'Yönetim', 'items' => $management];

        if ($user->isBusinessAdmin() || $canReports) {
            $analysis = [
                ['route' => 'reports.index', 'match' => 'reports.*', 'label' => 'Raporlar', 'icon' => 'chart'],
            ];

            if ($user->isBusinessAdmin()) {
                $analysis[] = ['route' => 'audit.index', 'match' => 'audit.*', 'label' => 'Denetim Kayıtları', 'icon' => 'clock'];
            }

            $groups[] = ['title' => 'Analiz', 'items' => $analysis];
        }
    }

    if ($user->isCustomer()) {
        $groups[] = ['title' => 'Hizmetler', 'items' => [
            ['route' => 'customer.reservations.new', 'match' => 'customer.reservations.new', 'label' => 'Yeni rezervasyon', 'icon' => 'plus'],
            ['route' => 'customer.reservations', 'match' => 'customer.reservations', 'label' => 'Rezervasyonlarım', 'icon' => 'calendar'],
            ['route' => 'customer.vehicles', 'match' => 'customer.vehicles', 'label' => 'Araçlarım', 'icon' => 'car'],
            ['route' => 'customer.subscriptions', 'match' => 'customer.subscriptions', 'label' => 'Aboneliklerim', 'icon' => 'ticket'],
            ['route' => 'customer.pickups', 'match' => 'customer.pickups', 'label' => 'Teslim yetkililerim', 'icon' => 'users'],
        ]];
    }

    if (! $user->isPlatformAdmin()) {
        $groups[] = ['title' => 'Destek', 'items' => [
            ['route' => 'feedback.index', 'match' => 'feedback.index', 'label' => 'Geri bildirim', 'icon' => 'chat', 'badge' => 'feedback'],
        ]];
    }

    $initial = mb_strtoupper(mb_substr($user->name, 0, 1));
@endphp
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Panel') · {{ config('app.name') }}</title>
    @include('partials.favicon')
    @include('partials.theme-init')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen" data-authenticated="1" x-data="{ nav: false }" @keydown.escape.window="nav = false">
    @include('partials.car-sprite')
    <a href="#icerik" class="skip-link">İçeriğe geç</a>
    <div x-show="nav" x-cloak x-transition.opacity class="fixed inset-0 z-30 bg-slate-950/60 backdrop-blur-sm lg:hidden" @click="nav = false"></div>

    <aside :class="nav ? 'translate-x-0' : '-translate-x-full'" class="side fixed inset-y-0 left-0 z-40 flex w-72 transform flex-col transition-transform duration-300 ease-out lg:inset-y-3 lg:left-3 lg:w-64 lg:translate-x-0">
        <div class="flex h-20 items-center gap-3 px-5">
            <x-brand class="h-9 w-9" />
            <span class="font-display text-xl font-semibold text-white">{{ config('app.name') }}</span>
        </div>

        <nav class="flex-1 overflow-y-auto px-3 pb-3" aria-label="Ana menü">
            @foreach ($groups as $group)
                <p class="side-title">{{ $group['title'] }}</p>

                <div class="space-y-1">
                    @foreach ($group['items'] as $item)
                        <a href="{{ route($item['route']) }}" @class(['side-link', 'is-active' => request()->routeIs($item['match'])]) @if (request()->routeIs($item['match'])) aria-current="page" @endif>
                            <span class="side-icon"><x-icon :name="$item['icon']" size="h-[18px] w-[18px]" /></span>
                            <span class="truncate">{{ $item['label'] }}</span>
                            @if (! empty($item['badge']))
                                <span x-data="feedbackBadge('{{ $item['badge'] }}')" x-show="count > 0" x-cloak class="ml-auto rounded-full bg-rose-500 px-1.5 text-[10px] font-bold text-white" x-text="count"></span>
                            @endif
                        </a>
                    @endforeach
                </div>
            @endforeach
        </nav>
    </aside>

    <div class="flex min-h-screen min-w-0 flex-col lg:pl-[17.5rem]">
        <header class="topbar sticky top-0 z-20 flex h-20 items-center gap-3 px-4 sm:px-6 lg:px-8">
            <button type="button" class="icon-btn lg:hidden" @click="nav = true" aria-label="Menüyü aç">
                <svg class="h-5 w-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5" /></svg>
            </button>

            <h1 class="min-w-0 truncate text-2xl font-bold sm:text-[2rem]">@yield('heading')</h1>

            <div class="ml-auto flex shrink-0 items-center gap-2.5">
                {{-- Bildirim zili --}}
                <div class="relative" x-data="notificationBell()" @keydown.escape.window="open = false" @click.outside="open = false">
                    <button type="button" @click="toggle()" class="icon-btn" aria-label="Bildirimler">
                        <x-icon name="bell" size="h-[18px] w-[18px]" />
                        <span x-show="count > 0" x-cloak class="absolute -right-1 -top-1 flex h-4 min-w-4 items-center justify-center rounded-full bg-rose-500 px-1 text-[10px] font-bold text-white shadow" x-text="count > 99 ? '99+' : count"></span>
                    </button>

                    <div x-show="open" x-cloak x-transition:enter="transition ease-out duration-150" x-transition:enter-start="opacity-0 scale-95 -translate-y-1" x-transition:enter-end="opacity-100 scale-100 translate-y-0" x-transition:leave="transition ease-in duration-100" x-transition:leave-start="opacity-100 scale-100" x-transition:leave-end="opacity-0 scale-95" class="card absolute right-0 z-50 mt-2 w-80 max-w-[calc(100vw-2rem)] origin-top-right overflow-hidden shadow-xl">
                        <div class="flex items-center justify-between border-b border-slate-200 px-4 py-3 dark:border-slate-800">
                            <span class="text-sm font-semibold">Bildirimler</span>
                            <button type="button" x-show="count > 0" class="link text-xs" @click="readAll()">Tümünü okundu yap</button>
                        </div>

                        <div class="max-h-96 overflow-y-auto">
                            <p x-show="loading" class="px-4 py-6 text-center text-sm text-slate-500 dark:text-slate-400">Yükleniyor…</p>
                            <p x-show="error" x-cloak class="field-error px-4" x-text="error"></p>
                            <x-empty-state x-show="!loading && !error && items.length === 0" x-cloak text="Henüz bildirim yok." :small="true" />

                            <template x-for="n in items" :key="n.id">
                                <button type="button" class="flex w-full gap-3 border-b border-slate-100 px-4 py-3 text-left transition last:border-0 hover:bg-indigo-50/60 dark:border-slate-800 dark:hover:bg-slate-800/60" @click="read(n)">
                                    <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full" :class="n.read ? 'bg-transparent' : tone(n.type)"></span>
                                    <span class="min-w-0">
                                        <span class="block text-sm" :class="n.read ? 'text-slate-600 dark:text-slate-300' : 'font-semibold'" x-text="n.title"></span>
                                        <span class="mt-0.5 line-clamp-2 block text-xs text-slate-500 dark:text-slate-400" x-text="n.body"></span>
                                        <span class="mt-1 block text-xs text-slate-400" x-text="ago(n.created_at)"></span>
                                    </span>
                                </button>
                            </template>
                        </div>

                        <a href="{{ route('notifications.index') }}" class="block border-t border-slate-200 px-4 py-2.5 text-center text-sm font-semibold text-indigo-600 transition hover:bg-indigo-50/60 dark:border-slate-800 dark:text-indigo-400 dark:hover:bg-slate-800/60">Tümünü gör</a>
                    </div>
                </div>

                <div class="hidden sm:block">@include('partials.theme-switcher')</div>

                {{-- Kullanıcı menüsü --}}
                <div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape.window="open = false">
                    <button type="button" class="user-chip" @click="open = !open" aria-haspopup="true" :aria-expanded="open">
                        <span class="avatar h-8 w-8 text-xs">{{ $initial }}</span>
                        <span class="hidden text-left leading-tight sm:block">
                            <span class="block text-sm font-semibold">{{ $user->name }}</span>
                            <span class="block text-xs text-slate-500 dark:text-slate-400">{{ $user->role->label() }}</span>
                        </span>
                        <x-icon name="chevron" size="hidden h-4 w-4 text-slate-500 sm:block" />
                    </button>

                    <div x-show="open" x-cloak x-transition:enter="transition ease-out duration-150" x-transition:enter-start="opacity-0 scale-95 -translate-y-1" x-transition:enter-end="opacity-100 scale-100 translate-y-0" x-transition:leave="transition ease-in duration-100" x-transition:leave-start="opacity-100 scale-100" x-transition:leave-end="opacity-0 scale-95" class="card absolute right-0 z-50 mt-2 w-64 origin-top-right p-1.5 shadow-xl">
                        <div class="px-3 py-2">
                            <p class="truncate text-sm font-semibold">{{ $user->name }}</p>
                            <p class="truncate text-xs text-slate-500 dark:text-slate-400">{{ $user->email }}</p>
                        </div>
                        <div class="my-1 h-px bg-slate-200 dark:bg-slate-800"></div>
                        <div class="px-3 py-2 sm:hidden">@include('partials.theme-switcher')</div>
                        <a href="{{ route('account.index') }}" class="menu-item"><x-icon name="user" size="h-4 w-4" /> Hesabım</a>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="menu-item !text-rose-600 hover:!bg-rose-500/10 dark:!text-rose-400"><x-icon name="logout" size="h-4 w-4" /> Çıkış yap</button>
                        </form>
                    </div>
                </div>
            </div>
        </header>

        <main id="icerik" tabindex="-1" class="flex-1 outline-none px-4 pb-10 pt-2 sm:px-6 lg:px-8">
            @yield('content')
        </main>
    </div>
</body>
</html>
