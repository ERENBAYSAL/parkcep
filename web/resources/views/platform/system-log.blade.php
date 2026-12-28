@extends('layouts.app')

@section('title', 'Sistem günlüğü')
@section('heading', 'Sistem günlüğü')

@section('content')
    <div x-data="platformSystemLog()" class="mx-auto max-w-6xl">
        <p class="max-w-3xl text-sm text-slate-500 dark:text-slate-400">Uygulamanın kaydettiği uyarı ve hata kayıtları, en yeni önce. Parola, belirteç ve e-posta benzeri değerler maskelenir; e-posta içerikleri hiç gösterilmez.</p>

        <form @submit.prevent="load()" class="mt-4 flex flex-wrap items-center gap-2">
            <select x-model="level" @change="load()" aria-label="Düzey" class="input w-48">
                <option value="error">Hatalar</option>
                <option value="warning">Uyarılar ve hatalar</option>
            </select>
            <input type="search" x-model="q" placeholder="Ara…" aria-label="Ara" class="input w-56">
            <button type="submit" class="btn btn-secondary">Ara</button>
            <button type="button" class="btn btn-secondary" @click="load()">Yenile</button>
        </form>

        <div x-show="error" x-cloak class="alert-error mt-4" role="alert" x-text="error"></div>

        <p class="mt-4 text-xs text-slate-500 dark:text-slate-400" x-show="!loading" x-cloak
           x-text="meta.file ? (meta.total + ' kayıt bulundu, ' + meta.shown + ' tanesi gösteriliyor · ' + meta.file + ' (' + kb(meta.size) + ')' + (meta.truncated ? ' · yalnızca dosyanın son bölümü taranır' : '')) : 'Günlük dosyası henüz yok.'"></p>

        <div class="card mt-2 overflow-hidden">
            <ul class="divide-y divide-slate-100 dark:divide-slate-800">
                <template x-for="(e, i) in items" :key="i">
                    <li class="px-5 py-3 text-sm">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="badge" :class="badge(e.level)" x-text="e.level"></span>
                            <span class="text-xs text-slate-500 dark:text-slate-400" x-text="when(e.time) + ' · ' + e.environment"></span>
                        </div>
                        <p class="mt-1 break-words font-medium" x-text="e.message"></p>
                        <details x-show="e.detail" x-cloak class="mt-1">
                            <summary class="cursor-pointer text-xs text-slate-500 dark:text-slate-400">Ayrıntı</summary>
                            <pre class="mt-1 max-h-64 overflow-auto whitespace-pre-wrap break-words rounded bg-slate-50 p-2 text-[11px] dark:bg-slate-800/60" x-text="e.detail"></pre>
                        </details>
                    </li>
                </template>
            </ul>

            <div x-show="!loading && items.length === 0 && !error" x-cloak>
                <x-empty-state text="Bu filtrede kayıt yok. Sistem sağlıklı görünüyor." />
            </div>
            <p x-show="loading" class="px-5 py-8 text-center text-sm text-slate-500 dark:text-slate-400">Yükleniyor…</p>
        </div>
    </div>
@endsection
