@extends('layouts.app')

@section('title', 'Geri bildirimler')
@section('heading', 'Geri bildirimler')

@section('content')
    <div x-data="platformFeedback()" class="mx-auto max-w-6xl">
        <p class="max-w-3xl text-sm text-slate-500 dark:text-slate-400">İşletme yöneticilerinden, personelden ve müşterilerden gelen sorun, şikayet, öneri ve sorular. Gönderene yanıt verebilir veya yalnızca platform ekibinin göreceği iç not bırakabilirsiniz.</p>

        <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap gap-1">
                <template x-for="t in tabs" :key="t[0]">
                    <button type="button" @click="setStatus(t[0])" :class="filters.status === t[0] ? 'bg-indigo-50 text-indigo-700 dark:bg-indigo-500/10 dark:text-indigo-300' : 'text-slate-500 hover:text-slate-700 dark:text-slate-400 dark:hover:text-slate-200'" class="rounded-lg px-3 py-1.5 text-sm font-medium">
                        <span x-text="t[1]"></span> <span class="ml-1 text-xs opacity-70" x-text="tabCount(t[0])"></span>
                    </button>
                </template>
            </div>

            <form @submit.prevent="load(1)" class="flex flex-wrap items-center gap-2">
                <select x-model="filters.type" @change="load(1)" aria-label="Tür" class="input w-36">
                    <option value="">Tüm türler</option>
                    <template x-for="t in typeOptions" :key="t.key">
                        <option :value="t.key" x-text="t.label"></option>
                    </template>
                </select>
                <input type="search" x-model="filters.q" placeholder="Ara…" aria-label="Ara" class="input w-48">
                <button type="submit" class="btn btn-secondary">Ara</button>
            </form>
        </div>

        <div x-show="notice" x-cloak class="alert-success mt-4" x-text="notice"></div>
        <div x-show="error" x-cloak class="alert-error mt-4" role="alert" x-text="error"></div>

        <div class="card mt-4 overflow-hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-slate-50 text-left text-xs text-slate-500 dark:bg-slate-900/60 dark:text-slate-400">
                        <tr>
                            <th scope="col" class="px-5 py-3 font-medium">Tür</th>
                            <th scope="col" class="px-5 py-3 font-medium">Konu</th>
                            <th scope="col" class="px-5 py-3 font-medium">Gönderen</th>
                            <th scope="col" class="px-5 py-3 font-medium">İşletme</th>
                            <th scope="col" class="px-5 py-3 font-medium">Öncelik</th>
                            <th scope="col" class="px-5 py-3 font-medium">Durum</th>
                            <th scope="col" class="px-5 py-3 font-medium">Son hareket</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        <template x-if="loading">
                            <tr><td colspan="7" class="px-5 py-8 text-center text-slate-500 dark:text-slate-400">Yükleniyor…</td></tr>
                        </template>
                        <template x-for="t in items" :key="t.id">
                            <tr class="cursor-pointer" @click="open(t)">
                                <td class="px-5 py-3"><span class="badge" :class="typeOf(t.type).cls" x-text="typeOf(t.type).label"></span></td>
                                <td class="px-5 py-3 font-medium" x-text="t.subject"></td>
                                <td class="px-5 py-3"><span x-text="t.submitter_name"></span><span class="block text-xs text-slate-500 dark:text-slate-400" x-text="t.submitter_title"></span></td>
                                <td class="px-5 py-3 text-slate-500 dark:text-slate-400" x-text="t.business ? t.business.name : '—'"></td>
                                <td class="px-5 py-3"><span class="badge" :class="priorityOf(t.priority).cls" x-text="priorityOf(t.priority).label"></span></td>
                                <td class="px-5 py-3"><span class="badge" :class="statusOf(t.status).cls" x-text="statusOf(t.status).label"></span></td>
                                <td class="whitespace-nowrap px-5 py-3 text-slate-500 dark:text-slate-400" x-text="when(t.last_activity_at)"></td>
                            </tr>
                        </template>
                        <template x-if="!loading && !error && items.length === 0">
                            <tr><td colspan="7"><x-empty-state text="Bu filtrede geri bildirim yok." /></td></tr>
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

        {{-- Ayrıntı ve yanıt --}}
        <x-modal show="detail.open" title="Geri bildirim" max="max-w-3xl" close="detail.open = false">
            <p x-show="detail.loading" class="mt-4 text-sm text-slate-500 dark:text-slate-400">Yükleniyor…</p>

            <template x-if="detail.ticket">
                <div class="mt-4 space-y-4">
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="badge" :class="typeOf(detail.ticket.type).cls" x-text="typeOf(detail.ticket.type).label"></span>
                            <span class="text-xs text-slate-500 dark:text-slate-400" x-text="when(detail.ticket.created_at)"></span>
                        </div>
                        <p class="mt-2 text-base font-semibold" x-text="detail.ticket.subject"></p>
                        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">
                            <span class="font-medium" x-text="detail.ticket.submitter.name"></span> · <span x-text="detail.ticket.submitter.title"></span> ·
                            <span x-text="detail.ticket.submitter.email"></span>
                            <span x-show="detail.ticket.business" x-cloak> · <span x-text="detail.ticket.business ? detail.ticket.business.name : ''"></span></span>
                        </p>
                        <p x-show="detail.ticket.context && detail.ticket.context !== '/feedback'" x-cloak class="mt-1 text-xs text-slate-500 dark:text-slate-400" x-text="'Hangi sayfadan: ' + pageLabel(detail.ticket.context)"></p>
                    </div>

                    <div class="max-h-72 space-y-3 overflow-y-auto">
                        <template x-for="m in detail.messages" :key="m.id">
                            <div class="rounded-lg p-3 text-sm" :class="m.internal ? 'border border-dashed border-amber-400 bg-amber-50 dark:bg-amber-500/10' : (m.from_platform ? 'ml-8 bg-indigo-50 dark:bg-indigo-500/10' : 'mr-8 bg-slate-50 dark:bg-slate-800/60')">
                                <div class="flex items-center justify-between gap-3 text-xs text-slate-500 dark:text-slate-400">
                                    <span><span class="font-semibold" x-text="m.author"></span> · <span x-text="m.title"></span><span x-show="m.internal" x-cloak class="badge badge-amber ml-2">İç not</span></span>
                                    <span x-text="when(m.created_at)"></span>
                                </div>
                                <p class="mt-1 whitespace-pre-line" x-text="m.body"></p>
                            </div>
                        </template>
                    </div>

                    <div x-show="detail.error" x-cloak class="alert-error" role="alert" x-text="detail.error"></div>
                    <div x-show="detail.ok" x-cloak class="alert-success" x-text="detail.ok"></div>

                    <form @submit.prevent="sendReply()" class="space-y-3">
                        <label for="d-reply" class="label">Yanıt veya not</label>
                        <textarea id="d-reply" rows="3" x-model="detail.reply" maxlength="4000" class="input"></textarea>
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <label class="flex items-center gap-2 text-sm"><input type="checkbox" x-model="detail.internal"> İç not (gönderen görmez)</label>
                            <button type="submit" class="btn btn-primary" :disabled="detail.busy || !detail.reply.trim()" x-text="detail.internal ? 'Notu ekle' : 'Yanıt gönder'"></button>
                        </div>
                    </form>

                    <div class="flex flex-wrap items-end gap-3 border-t border-slate-200 pt-4 dark:border-slate-800">
                        <div>
                            <label for="d-status" class="label">Durum</label>
                            <select id="d-status" x-model="detail.status" class="input w-40">
                                <option value="new">Yeni</option>
                                <option value="in_progress">İnceleniyor</option>
                                <option value="resolved">Çözüldü</option>
                                <option value="closed">Kapandı</option>
                            </select>
                        </div>
                        <div>
                            <label for="d-priority" class="label">Öncelik</label>
                            <select id="d-priority" x-model="detail.priority" class="input w-36">
                                <option value="low">Düşük</option>
                                <option value="normal">Normal</option>
                                <option value="high">Yüksek</option>
                            </select>
                        </div>
                        <button type="button" class="btn btn-secondary" :disabled="detail.busy" @click="saveTriage()">Durumu kaydet</button>
                    </div>
                </div>
            </template>
        </x-modal>
    </div>
@endsection
