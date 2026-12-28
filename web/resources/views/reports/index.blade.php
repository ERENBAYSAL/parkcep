@extends('layouts.app')

@section('title', 'Raporlar')
@section('heading', 'Raporlar')

@section('content')
    <div x-data="reportsPage()" class="mx-auto max-w-6xl">
        <div x-show="error && !result" x-cloak class="alert-error" role="alert" x-text="error"></div>

        <div x-show="loadingIndex" class="h-12 animate-pulse rounded-lg bg-slate-100 dark:bg-slate-800"></div>

        <div x-show="!loadingIndex && available.length === 0 && !error" x-cloak class="card p-10 text-center text-sm text-slate-500 dark:text-slate-400">Görüntüleyebileceğiniz bir rapor yok.</div>

        <div x-show="available.length > 0" x-cloak>
            {{-- Rapor seçimi --}}
            <div class="flex flex-wrap gap-2">
                <template x-for="r in available" :key="r.key">
                    <button type="button" @click="select(r.key)" class="rounded-lg border px-3.5 py-2 text-sm font-medium transition" :class="key === r.key ? 'border-indigo-600 bg-indigo-600 text-white dark:border-indigo-500 dark:bg-indigo-500' : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800'" x-text="title(r.key)"></button>
                </template>
            </div>

            {{-- Filtreler --}}
            <form @submit.prevent="load(1)" class="card mt-4 flex flex-wrap items-end gap-3 p-4">
                <div>
                    <label for="r-lot" class="label">Otopark</label>
                    <select id="r-lot" x-model="filters.lot" class="input w-52">
                        <option value="">Tüm otoparklar</option>
                        <template x-for="l in lots" :key="l.id">
                            <option :value="l.id" x-text="l.name"></option>
                        </template>
                    </select>
                </div>

                <template x-if="current() && current().uses_dates">
                    <div class="flex flex-wrap items-end gap-3">
                        <div>
                            <label for="r-from" class="label">Başlangıç</label>
                            <input id="r-from" type="date" x-model="filters.from" class="input">
                        </div>
                        <div>
                            <label for="r-to" class="label">Bitiş</label>
                            <input id="r-to" type="date" x-model="filters.to" class="input">
                        </div>
                    </div>
                </template>

                <div x-show="statusOptions().length > 0" x-cloak>
                    <label for="r-status" class="label">Durum</label>
                    <select id="r-status" x-model="filters.status" class="input w-44">
                        <option value="">Tümü</option>
                        <template x-for="s in statusOptions()" :key="s.key">
                            <option :value="s.key" x-text="s.label"></option>
                        </template>
                    </select>
                </div>

                <button type="submit" class="btn btn-primary" :disabled="loading">Uygula</button>

                <div class="ml-auto flex gap-2">
                    <button type="button" class="btn btn-secondary" :disabled="!result || exportBusy !== ''" @click="download('csv')" x-text="exportBusy === 'csv' ? 'Hazırlanıyor…' : 'CSV indir'"></button>
                    <button type="button" class="btn btn-secondary" :disabled="!result || exportBusy !== ''" @click="download('pdf')" x-text="exportBusy === 'pdf' ? 'Hazırlanıyor…' : 'PDF indir'"></button>
                    <button type="button" class="btn btn-secondary" :disabled="!result || exportBusy !== ''" @click="download('xlsx')" x-text="exportBusy === 'xlsx' ? 'Hazırlanıyor…' : 'Excel indir'"></button>
                </div>
            </form>

            <p class="mt-2 text-xs text-slate-500 dark:text-slate-400">Dışa aktarma, ekrandaki filtrelerle aynı veriyi içerir. Excel (.xlsx) dosyası biçimli sayılarla açılır; CSV dosyası da Excel’de doğrudan açılır.</p>

            <div x-show="exportError" x-cloak class="alert-error mt-3" role="alert" x-text="exportError"></div>
            <div x-show="error && available.length > 0" x-cloak class="alert-error mt-4" role="alert" x-text="error"></div>

            <div x-show="loading" class="mt-4 h-40 animate-pulse rounded-xl bg-slate-100 dark:bg-slate-800"></div>

            <template x-if="result && !loading">
                <div>
                    {{-- Özet --}}
                    <div class="stat-strip mt-4" style="--stat-min: 8rem">
                        <template x-for="f in result.summary_fields" :key="f.key">
                            <div class="stat-card">
                                <p class="stat-label" x-text="f.label"></p>
                                <p class="stat-value !text-3xl" x-text="summaryValue(f)"></p>
                            </div>
                        </template>
                    </div>

                    {{-- Tablo --}}
                    <div class="card mt-4 overflow-hidden">
                        <div class="overflow-x-auto">
                            <table class="min-w-full text-sm">
                                <thead class="bg-slate-50 text-left text-xs text-slate-500 dark:bg-slate-900/60 dark:text-slate-400">
                                    <tr>
                                        <template x-for="c in result.columns" :key="c.key">
                                            <th scope="col" class="px-4 py-3 font-medium" :class="rightAligned(c) && 'text-right'" :aria-sort="sortKey === c.key ? (sortDir === 'asc' ? 'ascending' : 'descending') : 'none'">
                                                <button type="button" class="inline-flex items-center gap-1 text-inherit font-medium hover:text-slate-900 dark:hover:text-slate-100" @click="sortBy(c)" :title="'Sırala: ' + c.label + ' (yalnızca bu sayfadaki satırlar)'">
                                                    <span x-text="c.label"></span>
                                                    <span aria-hidden="true" class="text-[10px]" x-text="sortKey === c.key ? (sortDir === 'asc' ? '▲' : '▼') : '⇅'"></span>
                                                </button>
                                            </th>
                                        </template>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                                    <template x-for="(row, i) in sortedRows()" :key="i">
                                        <tr>
                                            <template x-for="c in result.columns" :key="c.key">
                                                <td class="whitespace-nowrap px-4 py-3" :class="rightAligned(c) && 'text-right'" x-text="cell(c, row)"></td>
                                            </template>
                                        </tr>
                                    </template>

                                    <template x-if="result.data.length === 0">
                                        <tr><td :colspan="result.columns.length" class="px-5 py-10 text-center text-slate-500 dark:text-slate-400">Bu filtrelerle kayıt bulunamadı.</td></tr>
                                    </template>
                                </tbody>
                            </table>
                        </div>

                        <div x-show="result.meta.last_page > 1" x-cloak class="flex items-center justify-between border-t border-slate-200 px-5 py-3 text-sm dark:border-slate-800">
                            <span class="text-slate-500 dark:text-slate-400" x-text="'Sayfa ' + result.meta.current_page + ' / ' + result.meta.last_page + ' · ' + result.meta.total + ' kayıt'"></span>
                            <div class="flex gap-2">
                                <button type="button" class="btn btn-secondary px-3 py-1.5" :disabled="result.meta.current_page <= 1 || loading" @click="load(result.meta.current_page - 1)">Önceki</button>
                                <button type="button" class="btn btn-secondary px-3 py-1.5" :disabled="result.meta.current_page >= result.meta.last_page || loading" @click="load(result.meta.current_page + 1)">Sonraki</button>
                            </div>
                        </div>
                    </div>
                </div>
            </template>
        </div>
    </div>
@endsection
