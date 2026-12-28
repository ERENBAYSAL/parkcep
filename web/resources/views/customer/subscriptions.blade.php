@extends('layouts.app')

@section('title', 'Aboneliklerim')
@section('heading', 'Aboneliklerim')

@section('content')
    <div x-data="customerSubscriptions()" class="mx-auto max-w-5xl">
        <p class="max-w-2xl text-sm text-slate-500 dark:text-slate-400">Otoparklarda size tanımlanan abonelikler. Satın alma ve iptal işlemleri otopark işletmesi tarafından yapılır.</p>

        <div class="mt-4 flex flex-wrap gap-1">
            <template x-for="t in tabs" :key="t[0]">
                <button type="button" @click="setStatus(t[0])" :class="status === t[0] ? 'bg-indigo-50 text-indigo-700 dark:bg-indigo-500/10 dark:text-indigo-300' : 'text-slate-500 hover:text-slate-700 dark:text-slate-400 dark:hover:text-slate-200'" class="rounded-lg px-3 py-1.5 text-sm font-medium" x-text="t[1]"></button>
            </template>
        </div>

        <div x-show="error" x-cloak class="alert-error mt-4" role="alert" x-text="error"></div>

        <div class="card mt-4 overflow-hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-slate-50 text-left text-xs text-slate-500 dark:bg-slate-900/60 dark:text-slate-400">
                        <tr>
                            <th scope="col" class="px-5 py-3 font-medium">Plaka</th>
                            <th scope="col" class="px-5 py-3 font-medium">Otopark / Yer</th>
                            <th scope="col" class="px-5 py-3 font-medium">Süre</th>
                            <th scope="col" class="px-5 py-3 font-medium">Geçerlilik</th>
                            <th scope="col" class="px-5 py-3 font-medium">Ücret</th>
                            <th scope="col" class="px-5 py-3 font-medium">Durum</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        <template x-if="loading">
                            <tr><td colspan="6" class="px-5 py-8 text-center text-slate-500 dark:text-slate-400">Yükleniyor…</td></tr>
                        </template>
                        <template x-for="s in rows" :key="s.id">
                            <tr>
                                <td class="whitespace-nowrap px-5 py-3"><span class="plate" x-text="plate(s.plate)"></span></td>
                                <td class="px-5 py-3" x-text="(s.parking_lot ? s.parking_lot.name : '') + (s.parking_spot ? ' · ' + s.parking_spot.code : ' · genel kullanım')"></td>
                                <td class="whitespace-nowrap px-5 py-3" x-text="periodLabel(s.period)"></td>
                                <td class="whitespace-nowrap px-5 py-3 text-slate-500 dark:text-slate-400" x-text="when(s.starts_at) + ' → ' + when(s.ends_at)"></td>
                                <td class="whitespace-nowrap px-5 py-3 font-medium" x-text="s.formatted"></td>
                                <td class="px-5 py-3">
                                    <span class="badge" :class="statusOf(s).cls" x-text="statusOf(s).label"></span>
                                    <span x-show="s.expiring_soon" x-cloak class="badge badge-amber ml-1">Yakında bitiyor</span>
                                </td>
                            </tr>
                        </template>
                        <template x-if="!loading && !error && rows.length === 0">
                            <tr><td colspan="6"><x-empty-state text="Bu filtrede abonelik yok." /></td></tr>
                        </template>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
