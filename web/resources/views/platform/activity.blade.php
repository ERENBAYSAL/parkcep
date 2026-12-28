@extends('layouts.app')

@section('title', 'Etkinlik')
@section('heading', 'Platform etkinliği')

@section('content')
    <div x-data="platformActivity()" class="mx-auto max-w-6xl">
        <p class="max-w-3xl text-sm text-slate-500 dark:text-slate-400">Platform yöneticilerinin yaptığı işlemlerin değiştirilemez kaydı: işletme açma, durum değiştirme, hesap erişimi düzeltme ve geri bildirim yanıtları.</p>

        <div x-show="error" x-cloak class="alert-error mt-4" role="alert" x-text="error"></div>

        <div class="card mt-4 overflow-hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-slate-50 text-left text-xs text-slate-500 dark:bg-slate-900/60 dark:text-slate-400">
                        <tr>
                            <th scope="col" class="px-5 py-3 font-medium">Zaman</th>
                            <th scope="col" class="px-5 py-3 font-medium">İşlem</th>
                            <th scope="col" class="px-5 py-3 font-medium">Yapan</th>
                            <th scope="col" class="px-5 py-3 font-medium">İşletme</th>
                            <th scope="col" class="px-5 py-3 font-medium">Ayrıntı</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        <template x-if="loading">
                            <tr><td colspan="5" class="px-5 py-8 text-center text-slate-500 dark:text-slate-400">Yükleniyor…</td></tr>
                        </template>
                        <template x-for="r in rows" :key="r.id">
                            <tr>
                                <td class="whitespace-nowrap px-5 py-3 text-slate-500 dark:text-slate-400" x-text="when(r.created_at)"></td>
                                <td class="px-5 py-3 font-medium" x-text="actionLabel(r.action)"></td>
                                <td class="px-5 py-3" x-text="r.actor || '—'"></td>
                                <td class="px-5 py-3 text-slate-500 dark:text-slate-400" x-text="r.business || '—'"></td>
                                <td class="px-5 py-3 text-xs text-slate-500 dark:text-slate-400" x-text="detail(r)"></td>
                            </tr>
                        </template>
                        <template x-if="!loading && !error && rows.length === 0">
                            <tr><td colspan="5"><x-empty-state text="Henüz platform etkinliği yok." /></td></tr>
                        </template>
                    </tbody>
                </table>
            </div>

            <div x-show="meta.last_page > 1" x-cloak class="flex items-center justify-between border-t border-slate-200 px-5 py-3 text-sm dark:border-slate-800">
                <span class="text-slate-500 dark:text-slate-400" x-text="'Sayfa ' + meta.current_page + ' / ' + meta.last_page + ' · ' + meta.total + ' kayıt'"></span>
                <div class="flex gap-2">
                    <button type="button" class="btn btn-secondary px-3 py-1.5" :disabled="meta.current_page <= 1 || loading" @click="load(meta.current_page - 1)">Önceki</button>
                    <button type="button" class="btn btn-secondary px-3 py-1.5" :disabled="meta.current_page >= meta.last_page || loading" @click="load(meta.current_page + 1)">Sonraki</button>
                </div>
            </div>
        </div>
    </div>
@endsection
