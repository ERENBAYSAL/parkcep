@extends('layouts.app')

@section('title', 'Denetim kayıtları')
@section('heading', 'Denetim kayıtları')

@section('content')
    <div x-data="auditPage()" class="mx-auto max-w-6xl">
        <p class="max-w-3xl text-sm text-slate-500 dark:text-slate-400">Önemli işlemlerin değiştirilemez kaydı: kim, ne zaman, neyi yaptı. Kayıtlar silinemez ve düzenlenemez; yalnızca işletme yöneticisi görür.</p>

        <form @submit.prevent="load(1)" class="card mt-4 flex flex-wrap items-end gap-3 p-4">
            <div>
                <label for="a-action" class="label">İşlem</label>
                <select id="a-action" x-model="filters.action" class="input w-48">
                    <option value="">Tümü</option>
                    <template x-for="a in options.actions" :key="a">
                        <option :value="a" x-text="label(a)"></option>
                    </template>
                </select>
            </div>
            <div>
                <label for="a-user" class="label">Kullanıcı</label>
                <select id="a-user" x-model="filters.user_id" class="input w-48">
                    <option value="">Tümü</option>
                    <template x-for="u in options.users" :key="u.id">
                        <option :value="u.id" x-text="u.name"></option>
                    </template>
                </select>
            </div>
            <div>
                <label for="a-from" class="label">Başlangıç</label>
                <input id="a-from" type="date" x-model="filters.from" class="input">
            </div>
            <div>
                <label for="a-to" class="label">Bitiş</label>
                <input id="a-to" type="date" x-model="filters.to" class="input">
            </div>
            <button type="submit" class="btn btn-primary">Filtrele</button>
            <button type="button" class="btn btn-secondary" @click="clear()">Temizle</button>
        </form>

        <div x-show="error" x-cloak class="alert-error mt-4" role="alert" x-text="error"></div>

        <div class="card mt-4 overflow-hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-slate-50 text-left text-xs text-slate-500 dark:bg-slate-900/60 dark:text-slate-400">
                        <tr>
                            <th scope="col" class="px-5 py-3 font-medium">Zaman</th>
                            <th scope="col" class="px-5 py-3 font-medium">İşlem</th>
                            <th scope="col" class="px-5 py-3 font-medium">Kullanıcı</th>
                            <th scope="col" class="px-5 py-3 font-medium">Kayıt</th>
                            <th scope="col" class="px-5 py-3 font-medium">IP</th>
                            <th scope="col" class="cell-actions px-5 py-3 text-right font-medium">Ayrıntı</th>
                        </tr>
                    </thead>

                    <tbody x-show="loading">
                        <tr><td colspan="6" class="px-5 py-10 text-center text-slate-500 dark:text-slate-400">Yükleniyor…</td></tr>
                    </tbody>

                    <template x-for="r in rows" :key="r.id">
                        <tbody class="divide-y divide-slate-100 border-t border-slate-100 dark:divide-slate-800 dark:border-slate-800">
                            <tr>
                                <td class="whitespace-nowrap px-5 py-3 text-slate-500 dark:text-slate-400" x-text="when(r.created_at)"></td>
                                <td class="px-5 py-3 font-medium" x-text="label(r.action)"></td>
                                <td class="px-5 py-3">
                                    <span x-text="r.user ? r.user.name : 'Sistem / giriş yapmamış'"></span>
                                    <span x-show="r.user" class="block text-xs text-slate-500 dark:text-slate-400" x-text="r.user ? r.user.role : ''"></span>
                                </td>
                                <td class="whitespace-nowrap px-5 py-3" x-text="subject(r)"></td>
                                <td class="whitespace-nowrap px-5 py-3 font-mono text-xs text-slate-500 dark:text-slate-400" x-text="r.ip_address || '—'"></td>
                                <td class="cell-actions whitespace-nowrap px-5 py-3 text-right">
                                    <button type="button" x-show="hasDetails(r)" x-cloak class="link text-sm" @click="toggle(r)" x-text="open === r.id ? 'Gizle' : 'Göster'"></button>
                                </td>
                            </tr>
                            <tr x-show="open === r.id" x-cloak>
                                <td colspan="6" class="bg-slate-50 px-5 py-3 dark:bg-slate-900/60">
                                    <dl class="grid gap-x-6 gap-y-1 text-xs sm:grid-cols-2">
                                        <template x-for="d in details(r)" :key="d[0]">
                                            <div class="flex gap-2"><dt class="font-mono text-slate-500 dark:text-slate-400" x-text="d[0]"></dt><dd class="min-w-0 break-words font-medium" x-text="d[1]"></dd></div>
                                        </template>
                                    </dl>
                                </td>
                            </tr>
                        </tbody>
                    </template>

                    <tbody x-show="!loading && !error && rows.length === 0" x-cloak>
                        <tr><td colspan="6"><x-empty-state text="Bu filtrelerle kayıt bulunamadı." /></td></tr>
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
