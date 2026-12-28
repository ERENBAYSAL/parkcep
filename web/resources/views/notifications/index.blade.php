@extends('layouts.app')

@section('title', 'Bildirimler')
@section('heading', 'Bildirimler')

@section('content')
    <div x-data="notificationsPage()" class="mx-auto max-w-3xl">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex gap-1">
                <button type="button" @click="setFilter(false)" :class="!onlyUnread ? 'bg-indigo-50 text-indigo-700 dark:bg-indigo-500/10 dark:text-indigo-300' : 'text-slate-500 hover:text-slate-700 dark:text-slate-400 dark:hover:text-slate-200'" class="rounded-lg px-3 py-1.5 text-sm font-medium">Tümü</button>
                <button type="button" @click="setFilter(true)" :class="onlyUnread ? 'bg-indigo-50 text-indigo-700 dark:bg-indigo-500/10 dark:text-indigo-300' : 'text-slate-500 hover:text-slate-700 dark:text-slate-400 dark:hover:text-slate-200'" class="rounded-lg px-3 py-1.5 text-sm font-medium">Okunmamış <span x-show="unread > 0" class="ml-1 rounded-full bg-rose-500 px-1.5 text-[11px] text-white" x-text="unread"></span></button>
            </div>

            <button type="button" class="btn btn-secondary px-3 py-1.5" :disabled="unread === 0" @click="readAll()">Tümünü okundu yap</button>
        </div>

        <div x-show="error" x-cloak class="alert-error mt-4" role="alert" x-text="error"></div>

        <div x-show="loading" class="mt-4 h-32 animate-pulse rounded-xl bg-slate-100 dark:bg-slate-800"></div>

        <div class="mt-4 space-y-2" x-show="!loading">
            <template x-for="n in items" :key="n.id">
                <button type="button" class="card flex w-full gap-3 p-4 text-left transition hover:border-indigo-300 dark:hover:border-indigo-500/50" @click="read(n)">
                    <span class="mt-1.5 h-2.5 w-2.5 shrink-0 rounded-full" :class="n.read ? 'bg-slate-300 dark:bg-slate-700' : tone(n.type)"></span>
                    <span class="min-w-0 flex-1">
                        <span class="flex items-start justify-between gap-3">
                            <span class="text-sm" :class="n.read ? 'text-slate-600 dark:text-slate-300' : 'font-semibold'" x-text="n.title"></span>
                            <span class="shrink-0 text-xs text-slate-500 dark:text-slate-400" :title="full(n.created_at)" x-text="ago(n.created_at)"></span>
                        </span>
                        <span class="mt-1 block text-sm text-slate-500 dark:text-slate-400" x-text="n.body"></span>
                    </span>
                </button>
            </template>

            <div x-show="!error && items.length === 0" x-cloak class="card"><x-empty-state text="Burada gösterilecek bildirim yok." /></div>
        </div>

        <div x-show="meta.last_page > 1" x-cloak class="mt-4 flex items-center justify-between text-sm">
            <span class="text-slate-500 dark:text-slate-400" x-text="'Sayfa ' + meta.current_page + ' / ' + meta.last_page"></span>
            <div class="flex gap-2">
                <button type="button" class="btn btn-secondary px-3 py-1.5" :disabled="meta.current_page <= 1 || loading" @click="load(meta.current_page - 1)">Önceki</button>
                <button type="button" class="btn btn-secondary px-3 py-1.5" :disabled="meta.current_page >= meta.last_page || loading" @click="load(meta.current_page + 1)">Sonraki</button>
            </div>
        </div>
    </div>
@endsection
