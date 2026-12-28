@extends('layouts.app')

@section('title', 'Geri bildirim')
@section('heading', 'Geri bildirim')

@section('content')
    <div x-data="feedbackPage()" class="mx-auto max-w-5xl">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <p class="max-w-2xl text-sm text-slate-500 dark:text-slate-400">Karşılaştığınız bir sorunu, şikayetinizi, önerinizi veya sorunuzu platform ekibine iletin. Yanıtlar bu sayfada görünür.</p>
            <button type="button" class="btn btn-primary" @click="openNew()"><x-icon name="plus" size="h-4 w-4" /> Yeni geri bildirim</button>
        </div>

        <div x-show="notice" x-cloak class="alert-success mt-4 flex items-center justify-between gap-3">
            <span x-text="notice"></span>
            <button type="button" class="link text-sm" @click="notice = ''">Kapat</button>
        </div>
        <div x-show="error" x-cloak class="alert-error mt-4" role="alert" x-text="error"></div>

        <div class="card mt-4 overflow-hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-slate-50 text-left text-xs text-slate-500 dark:bg-slate-900/60 dark:text-slate-400">
                        <tr>
                            <th scope="col" class="px-5 py-3 font-medium">Tür</th>
                            <th scope="col" class="px-5 py-3 font-medium">Konu</th>
                            <th scope="col" class="px-5 py-3 font-medium">Durum</th>
                            <th scope="col" class="px-5 py-3 font-medium">Son hareket</th>
                            <th scope="col" class="px-5 py-3 text-right font-medium"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        <template x-if="loading">
                            <tr><td colspan="5" class="px-5 py-8 text-center text-slate-500 dark:text-slate-400">Yükleniyor…</td></tr>
                        </template>
                        <template x-for="t in items" :key="t.id">
                            <tr class="cursor-pointer" @click="openThread(t)">
                                <td class="px-5 py-3"><span class="badge" :class="typeOf(t.type).cls" x-text="typeOf(t.type).label"></span></td>
                                <td class="px-5 py-3 font-medium" x-text="t.subject"></td>
                                <td class="px-5 py-3">
                                    <span class="badge" :class="statusOf(t.status).cls" x-text="statusOf(t.status).label"></span>
                                    <span x-show="t.unread" x-cloak class="badge badge-red ml-1">Yeni yanıt</span>
                                </td>
                                <td class="whitespace-nowrap px-5 py-3 text-slate-500 dark:text-slate-400" x-text="when(t.last_activity_at)"></td>
                                <td class="px-5 py-3 text-right"><span class="link text-sm">Aç</span></td>
                            </tr>
                        </template>
                        <template x-if="!loading && !error && items.length === 0">
                            <tr><td colspan="5"><x-empty-state text="Henüz geri bildirim göndermediniz." /></td></tr>
                        </template>
                    </tbody>
                </table>
            </div>

            <div x-show="meta.last_page > 1" x-cloak class="flex items-center justify-between border-t border-slate-200 px-5 py-3 text-sm dark:border-slate-800">
                <span class="text-slate-500 dark:text-slate-400" x-text="'Sayfa ' + meta.current_page + ' / ' + meta.last_page"></span>
                <div class="flex gap-2">
                    <button type="button" class="btn btn-secondary px-3 py-1.5" :disabled="meta.current_page <= 1 || loading" @click="load(meta.current_page - 1)">Önceki</button>
                    <button type="button" class="btn btn-secondary px-3 py-1.5" :disabled="meta.current_page >= meta.last_page || loading" @click="load(meta.current_page + 1)">Sonraki</button>
                </div>
            </div>
        </div>

        {{-- Yeni geri bildirim --}}
        <x-modal show="formOpen" title="Yeni geri bildirim" max="max-w-lg" close="formOpen = false">
            <form @submit.prevent="submit()" class="mt-4 space-y-4">
                <div x-show="formError" x-cloak class="alert-error" role="alert" x-text="formError"></div>

                <div>
                    <label for="f-type" class="label">Tür</label>
                    <select id="f-type" x-model="form.type" class="input">
                        <template x-for="t in types" :key="t.key">
                            <option :value="t.key" x-text="t.label"></option>
                        </template>
                    </select>
                </div>

                <div>
                    <label for="f-subject" class="label">Konu</label>
                    <input id="f-subject" type="text" x-model="form.subject" maxlength="150" class="input" :class="fieldError('subject') && 'input-error'">
                    <p class="field-error" x-show="fieldError('subject')" x-text="fieldError('subject')"></p>
                </div>

                <div>
                    <label for="f-body" class="label">Açıklama</label>
                    <textarea id="f-body" rows="6" x-model="form.body" maxlength="4000" class="input" :class="fieldError('body') && 'input-error'" placeholder="Ne oldu, nerede karşılaştınız, ne bekliyordunuz?"></textarea>
                    <p class="field-error" x-show="fieldError('body')" x-text="fieldError('body')"></p>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Parolanızı veya kişisel bilgilerinizi yazmayın. Mesajla birlikte gönderdiğiniz sayfanın adresi de iletilir.</p>
                </div>

                <div class="flex justify-end gap-2">
                    <button type="button" class="btn btn-secondary" @click="formOpen = false">Vazgeç</button>
                    <button type="submit" class="btn btn-primary" :disabled="busy" x-text="busy ? 'Gönderiliyor…' : 'Gönder'"></button>
                </div>
            </form>
        </x-modal>

        {{-- Konuşma --}}
        <x-modal show="thread.open" title="Geri bildirim" max="max-w-2xl" close="thread.open = false">
            <p x-show="thread.loading" class="mt-4 text-sm text-slate-500 dark:text-slate-400">Yükleniyor…</p>
            <div x-show="thread.error" x-cloak class="alert-error mt-4" role="alert" x-text="thread.error"></div>

            <template x-if="thread.ticket">
                <div class="mt-4">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="badge" :class="typeOf(thread.ticket.type).cls" x-text="typeOf(thread.ticket.type).label"></span>
                        <span class="badge" :class="statusOf(thread.ticket.status).cls" x-text="statusOf(thread.ticket.status).label"></span>
                        <span class="text-xs text-slate-500 dark:text-slate-400" x-text="when(thread.ticket.created_at)"></span>
                    </div>
                    <p class="mt-2 font-semibold" x-text="thread.ticket.subject"></p>

                    <div class="mt-4 max-h-80 space-y-3 overflow-y-auto">
                        <template x-for="m in thread.messages" :key="m.id">
                            <div class="rounded-lg p-3 text-sm" :class="m.mine ? 'ml-8 bg-slate-50 dark:bg-slate-800/60' : 'mr-8 bg-indigo-50 dark:bg-indigo-500/10'">
                                <div class="flex items-center justify-between gap-3 text-xs text-slate-500 dark:text-slate-400">
                                    <span class="font-semibold" x-text="m.author"></span>
                                    <span x-text="when(m.created_at)"></span>
                                </div>
                                <p class="mt-1 whitespace-pre-line" x-text="m.body"></p>
                            </div>
                        </template>
                    </div>

                    <form x-show="thread.ticket.status !== 'closed' && (thread.ticket.status !== 'resolved' || thread.reopen)" @submit.prevent="sendReply()" class="mt-4 space-y-3">
                        <label for="t-reply" class="label">Yanıt yaz</label>
                        <textarea id="t-reply" rows="3" x-model="thread.reply" maxlength="4000" class="input"></textarea>
                        <div class="flex justify-end">
                            <button type="submit" class="btn btn-primary" :disabled="thread.busy || !thread.reply.trim()" x-text="thread.busy ? 'Gönderiliyor…' : (thread.ticket.status === 'resolved' ? 'Yeniden aç ve gönder' : 'Gönder')"></button>
                        </div>
                    </form>
                    <p x-show="thread.ticket.status === 'closed'" x-cloak class="mt-4 text-xs text-slate-500 dark:text-slate-400">Bu geri bildirim kapatıldı. Devam etmek için yeni bir geri bildirim oluşturun.</p>

                    <div x-show="thread.ticket.status === 'resolved' && !thread.reopen" x-cloak class="mt-4 rounded-lg border border-emerald-200 bg-emerald-50 p-4 dark:border-emerald-500/30 dark:bg-emerald-500/10">
                        <p class="text-sm font-semibold text-emerald-800 dark:text-emerald-300">Bu konu çözüldü olarak işaretlendi.</p>
                        <p class="mt-1 text-xs text-emerald-700/80 dark:text-emerald-300/80">Sorun devam ediyorsa konuyu yeniden açıp yazabilirsiniz.</p>
                        <button type="button" class="btn btn-secondary mt-3" @click="thread.reopen = true">Sorun devam ediyor, yeniden aç</button>
                    </div>
                </div>
            </template>
        </x-modal>
    </div>
@endsection
