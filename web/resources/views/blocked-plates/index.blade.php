@extends('layouts.app')

@section('title', 'İstenmeyen Plakalar')
@section('heading', 'İstenmeyen Plakalar')

@section('content')
    <div x-data="blockedPlatesPage()" class="mx-auto max-w-6xl">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="max-w-2xl text-sm text-slate-500 dark:text-slate-400">Listedeki araç otoparklarınızın hiçbirine alınmaz, rezervasyon yapamaz ve abone olamaz. Personel plakayı yazınca nedeniyle birlikte uyarı görür.</p>
            <button type="button" class="btn btn-primary" @click="openCreate()"><x-icon name="plus" size="h-4 w-4" /> Plaka ekle</button>
        </div>

        <div x-show="notice" x-cloak class="alert-success mt-4 flex items-center justify-between gap-3" role="status"><span x-text="notice"></span><button type="button" class="link text-sm" @click="notice = ''; warning = ''">Kapat</button></div>
        <div x-show="warning" x-cloak class="alert-warning mt-3" role="status" x-text="warning"></div>
        <div x-show="error" x-cloak class="alert-error mt-4" role="alert" x-text="error"></div>

        <form @submit.prevent="load()" class="mt-5 flex gap-2">
            <input type="text" x-model="q" maxlength="12" placeholder="Plaka ara" aria-label="Plaka ara" autocomplete="off" class="input w-44 uppercase">
            <button type="submit" class="btn btn-secondary">Ara</button>
        </form>

        <div class="card mt-4 overflow-hidden">
            <div x-show="!loading && !error && rows.length === 0" x-cloak>
                <x-empty-state x-text-from="q ? 'Bu plaka listede yok.' : 'Listede plaka yok.'" />
            </div>

            <div x-show="loading || rows.length > 0" class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-slate-50 text-left text-xs text-slate-500 dark:bg-slate-900/60 dark:text-slate-400">
                        <tr>
                            <th scope="col" class="px-5 py-3 font-medium">Plaka</th>
                            <th scope="col" class="px-5 py-3 font-medium">Neden</th>
                            <th scope="col" class="px-5 py-3 font-medium">Ekleyen</th>
                            <th scope="col" class="px-5 py-3 font-medium">Kapıya son gelişi</th>
                            <th scope="col" class="cell-actions px-5 py-3 text-right font-medium">İşlem</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        <template x-if="loading && rows.length === 0">
                            <tr><td colspan="5" class="px-5 py-10 text-center text-slate-500 dark:text-slate-400">Yükleniyor…</td></tr>
                        </template>

                        <template x-for="r in rows" :key="r.id">
                            <tr>
                                <td class="whitespace-nowrap px-5 py-3"><span class="plate" x-text="r.plate_formatted"></span></td>
                                <td class="px-5 py-3 break-words" x-text="r.reason"></td>
                                <td class="px-5 py-3"><span x-text="r.created_by"></span> <span class="block text-xs text-slate-500 dark:text-slate-400" x-text="when(r.created_at)"></span></td>
                                <td class="px-5 py-3"><span x-text="r.last_seen_at ? when(r.last_seen_at) : 'Gelmedi'"></span> <span class="block text-xs text-slate-500 dark:text-slate-400" x-show="r.last_seen_lot" x-text="r.last_seen_lot"></span></td>
                                <td class="cell-actions px-5 py-3 text-right"><button type="button" class="link" @click="removeTarget = r; actionError = ''">Listeden çıkar</button></td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
        </div>

        <div x-show="meta && meta.last_page > 1" x-cloak class="mt-4 flex items-center justify-between gap-3 text-sm">
            <button type="button" class="btn btn-secondary" :disabled="loading || (meta && meta.current_page <= 1)" @click="load(meta.current_page - 1)">Önceki</button>
            <span x-text="meta ? 'Sayfa ' + meta.current_page + ' / ' + meta.last_page : ''"></span>
            <button type="button" class="btn btn-secondary" :disabled="loading || (meta && meta.current_page >= meta.last_page)" @click="load(meta.current_page + 1)">Sonraki</button>
        </div>

        <x-modal show="formOpen" title="İstenmeyen plaka ekle" max="max-w-md" close="formOpen = false">
            <form @submit.prevent="save()" class="mt-4 space-y-4" novalidate>
                <div x-show="formError" x-cloak class="alert-error" role="alert" x-text="formError"></div>
                <div>
                    <label for="b-plate" class="label">Plaka</label>
                    <div class="plate-box" :class="err('plate') && 'is-error'"><span aria-hidden="true">TR</span><input id="b-plate" type="text" x-plate x-model="form.plate" maxlength="12" autocomplete="off" placeholder="34 ABC 123" class="uppercase"></div>
                    <p class="field-error" x-show="err('plate')" x-text="err('plate')"></p>
                </div>
                <div>
                    <label for="b-reason" class="label">Neden</label>
                    <input id="b-reason" type="text" x-model="form.reason" maxlength="200" autocomplete="off" class="input" :class="err('reason') && 'input-error'">
                    <p class="field-error" x-show="err('reason')" x-text="err('reason')"></p>
                    <div class="mt-2 flex flex-wrap gap-2">
                        <template x-for="t in reasons" :key="t"><button type="button" class="chip" :class="form.reason === t && 'is-on'" @click="form.reason = t" x-text="t"></button></template>
                    </div>
                    <p class="mt-2 text-xs text-slate-500 dark:text-slate-400">Yalnızca yaşanan olayı yazın. Müşteri bu notu görmez, personel görür.</p>
                </div>
                <div class="flex justify-end gap-2">
                    <button type="button" class="btn btn-secondary" @click="formOpen = false">Vazgeç</button>
                    <button type="submit" class="btn btn-primary" :disabled="saving" x-text="saving ? 'Ekleniyor…' : 'Listeye ekle'"></button>
                </div>
            </form>
        </x-modal>

        <x-modal show="removeTarget" title="Listeden çıkar" max="max-w-md" close="removeTarget = null">
            <template x-if="removeTarget">
                <div class="mt-4 space-y-4">
                    <p class="text-sm"><b x-text="removeTarget.plate_formatted"></b> listeden çıkarılacak ve yeniden otoparklarınıza girebilecek.</p>
                    <p class="field-error" role="alert" x-show="actionError" x-text="actionError"></p>
                    <div class="flex justify-end gap-2">
                        <button type="button" class="btn btn-secondary" @click="removeTarget = null">Vazgeç</button>
                        <button type="button" class="btn btn-primary" :disabled="busy" @click="remove()">Listeden çıkar</button>
                    </div>
                </div>
            </template>
        </x-modal>
    </div>
@endsection
