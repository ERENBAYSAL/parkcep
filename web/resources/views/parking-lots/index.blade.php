@extends('layouts.app')

@section('title', 'Otoparklar')
@section('heading', 'Otoparklar')

@section('content')
    @php($canManage = auth()->user()->isBusinessAdmin())

    <div x-data="lotsPage(@js($canManage))" class="mx-auto max-w-6xl">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="text-sm text-slate-500 dark:text-slate-400">Otoparklarınızın anlık doluluğu. Ayrıntı ve park yeri planı için bir karta tıklayın.</p>

            @if ($canManage)
                <button type="button" class="btn btn-primary" @click="openCreate()">
                    <x-icon name="plus" size="h-4 w-4" /> Yeni otopark
                </button>
            @endif
        </div>

        <div x-show="error" x-cloak class="alert-error mt-4" role="alert">
            <span x-text="error"></span>
            <button type="button" class="link ml-2" @click="load()">Tekrar dene</button>
        </div>

        <div x-show="loading" class="mt-5 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            <div class="card h-48 animate-pulse"></div>
            <div class="card h-48 animate-pulse"></div>
            <div class="card h-48 animate-pulse"></div>
        </div>

        <div x-show="!loading && !error && lots.length === 0" x-cloak class="card mt-5 p-10 text-center">
            <p class="font-medium">Henüz otopark yok</p>
            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">
                @if ($canManage)
                    “Yeni otopark” ile ilkini ekleyin, ardından park yerlerini planlayın.
                @else
                    Size atanmış bir otopark bulunmuyor.
                @endif
            </p>
        </div>

        <div x-show="!loading" class="mt-5 grid gap-4 md:grid-cols-2" :class="lots.length > 2 && 'xl:grid-cols-3'">
            <template x-for="lot in lots" :key="lot.id">
                <a :href="'/parking-lots/' + lot.id" class="card block p-5 transition hover:border-indigo-300 hover:shadow-md dark:hover:border-indigo-500/50">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <h2 class="truncate font-semibold" x-text="lot.name"></h2>
                            <p class="mt-0.5 truncate text-xs text-slate-500 dark:text-slate-400" x-text="lot.address || 'Adres girilmemiş'"></p>
                        </div>
                        <span class="badge shrink-0" :class="lot.status !== 'active' ? 'badge-gray' : (lot.closure_now ? 'badge-amber' : 'badge-green')" x-text="lot.status !== 'active' ? 'Pasif' : (lot.closure_now ? 'Geçici kapalı' : 'Aktif')"></span>
                    </div>

                    <div class="mt-4 flex items-baseline gap-2">
                        <span class="font-display text-5xl font-bold" x-text="lot.capacity ? '%' + rate(lot) : '—'"></span>
                        <span class="text-xs text-slate-500 dark:text-slate-400" x-text="lot.capacity ? lot.capacity.total_capacity + ' park yeri' : ''"></span>
                    </div>

                    <div class="lane lane-floor mt-4" aria-hidden="true">
                        <template x-for="(state, i) in cells(lot)" :key="i"><span class="lane-bay" :data-s="state"><template x-if="state === 'occupied'"><x-car x-bind:style="'--car:' + paint(i)" /></template></span></template>
                    </div>

                    <div class="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-xs text-slate-600 dark:text-slate-300">
                        <template x-for="key in order" :key="key">
                            <span class="inline-flex items-center gap-1.5"><span class="h-2 w-2 rounded-full" :class="dot(key)"></span><span x-text="label(key)"></span> <b x-text="count(lot, key)"></b></span>
                        </template>
                    </div>

                    <div class="mt-4 flex flex-wrap gap-1.5">
                        <span class="badge badge-gray" x-text="modeLabel(lot)"></span>
                        <span class="badge badge-gray" x-text="lot.allow_walk_ins ? 'Rezervasyonsuz kabul açık' : 'Rezervasyonsuz kabul kapalı'"></span>
                        <span class="badge badge-gray" x-text="subLabel(lot)"></span>
                    </div>
                </a>
            </template>
        </div>

        @if ($canManage)
            <div x-show="createOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4" @keydown.escape.window="createOpen = false">
                <div class="absolute inset-0 bg-slate-900/60" @click="createOpen = false"></div>
                <div class="card relative w-full max-w-md p-6" role="dialog" aria-modal="true" aria-labelledby="lot-create-title">
                    <h2 id="lot-create-title" class="text-lg font-semibold">Yeni otopark</h2>

                    <form @submit.prevent="create()" class="mt-4 space-y-4">
                        <div x-show="formError" x-cloak class="alert-error" role="alert" x-text="formError"></div>

                        <div>
                            <label for="lot-name" class="label">Otopark adı</label>
                            <input id="lot-name" type="text" x-ref="name" x-model="form.name" maxlength="150" required class="input" :class="err('name') && 'input-error'">
                            <p class="field-error" x-show="err('name')" x-text="err('name')"></p>
                        </div>

                        <div>
                            <label for="lot-address" class="label">Adres <span class="font-normal text-slate-500 dark:text-slate-400">(isteğe bağlı)</span></label>
                            <input id="lot-address" type="text" x-model="form.address" maxlength="500" class="input" :class="err('address') && 'input-error'">
                            <p class="field-error" x-show="err('address')" x-text="err('address')"></p>
                        </div>

                        <div class="flex justify-end gap-2">
                            <button type="button" class="btn btn-secondary" @click="createOpen = false">Vazgeç</button>
                            <button type="submit" class="btn btn-primary" :disabled="saving" x-text="saving ? 'Oluşturuluyor…' : 'Oluştur'"></button>
                        </div>
                    </form>
                </div>
            </div>
        @endif
    </div>
@endsection
