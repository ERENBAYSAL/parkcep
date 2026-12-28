@extends('layouts.app')

@section('title', 'Personel')
@section('heading', 'Personel')

@section('content')
    <div x-data="staffPage()" class="mx-auto max-w-6xl">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="max-w-2xl text-sm text-slate-500 dark:text-slate-400">Personel yalnızca atandığı otoparklarda ve verilen izinler kapsamında çalışır. Tarife, personel ve gelir yönetimi yalnızca işletme yöneticisindedir.</p>
            <button type="button" class="btn btn-primary" @click="openCreate()"><x-icon name="plus" size="h-4 w-4" /> Yeni personel</button>
        </div>

        <div x-show="notice" x-cloak class="alert-success mt-4 flex items-center justify-between gap-3">
            <span x-text="notice"></span>
            <button type="button" class="link text-sm" @click="notice = ''">Kapat</button>
        </div>

        <div x-show="error" x-cloak class="alert-error mt-4" role="alert">
            <span x-text="error"></span>
            <button type="button" class="link ml-2" @click="load(meta.current_page)">Tekrar dene</button>
        </div>

        <div class="card mt-4 overflow-hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-slate-50 text-left text-xs text-slate-500 dark:bg-slate-900/60 dark:text-slate-400">
                        <tr>
                            <th scope="col" class="px-5 py-3 font-medium">Personel</th>
                            <th scope="col" class="px-5 py-3 font-medium">İzinler</th>
                            <th scope="col" class="px-5 py-3 font-medium">Otoparklar</th>
                            <th scope="col" class="px-5 py-3 font-medium">Durum</th>
                            <th scope="col" class="cell-actions px-5 py-3 text-right font-medium">İşlem</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        <template x-if="loading">
                            <tr><td colspan="5" class="px-5 py-10 text-center text-slate-500 dark:text-slate-400">Yükleniyor…</td></tr>
                        </template>

                        <template x-for="s in rows" :key="s.id">
                            <tr>
                                <td class="px-5 py-3">
                                    <p class="font-medium" x-text="s.name"></p>
                                    <p class="text-xs text-slate-500 dark:text-slate-400" x-text="s.email"></p>
                                </td>
                                <td class="px-5 py-3">
                                    <div class="flex max-w-xs flex-wrap gap-1">
                                        <template x-for="p in s.permissions" :key="p">
                                            <span class="badge badge-gray" x-text="permLabel(p)"></span>
                                        </template>
                                        <span x-show="s.permissions.length === 0" class="text-xs text-slate-500 dark:text-slate-400">İzin yok</span>
                                    </div>
                                </td>
                                <td class="px-5 py-3">
                                    <div class="flex max-w-xs flex-wrap gap-1">
                                        <template x-for="id in s.parking_lot_ids" :key="id">
                                            <span class="badge badge-blue" x-text="lotName(id)"></span>
                                        </template>
                                        <span x-show="s.parking_lot_ids.length === 0" class="text-xs text-slate-500 dark:text-slate-400">Atanmamış</span>
                                    </div>
                                </td>
                                <td class="px-5 py-3"><span class="badge" :class="statusOf(s).cls" x-text="statusOf(s).label"></span></td>
                                <td class="cell-actions whitespace-nowrap px-5 py-3 text-right">
                                    <button type="button" class="link mr-3 text-sm" @click="openEdit(s)">Düzenle</button>
                                    <button type="button" x-show="!s.activated" x-cloak class="link mr-3 text-sm" @click="resend(s)">Aktivasyon kodu</button>
                                    <button type="button" x-show="s.activated" x-cloak class="text-sm font-medium" :class="s.is_active ? 'text-red-600 hover:text-red-500 dark:text-red-400' : 'text-indigo-600 hover:text-indigo-500 dark:text-indigo-400'" @click="askToggle(s)" x-text="s.is_active ? 'Devre dışı bırak' : 'Etkinleştir'"></button>
                                </td>
                            </tr>
                        </template>

                        <template x-if="!loading && !error && rows.length === 0">
                            <tr><td colspan="5" class="px-5 py-10 text-center text-slate-500 dark:text-slate-400">Henüz personel yok. “Yeni personel” ile ilkini ekleyin.</td></tr>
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

        {{-- Oluştur / düzenle --}}
        <x-modal show="editor.open" title="Personel" max="max-w-xl" close="editor.open = false">
            <form @submit.prevent="saveEditor()" class="mt-4 space-y-4">
                <div x-show="editor.error" x-cloak class="alert-error" role="alert" x-text="editor.error"></div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="p-name" class="label">Ad soyad</label>
                        <input id="p-name" type="text" x-model="editor.name" maxlength="150" required class="input" :class="fe('name') && 'input-error'">
                        <p class="field-error" x-show="fe('name')" x-text="fe('name')"></p>
                    </div>

                    <div>
                        <label for="p-email" class="label">E-posta</label>
                        <input id="p-email" type="email" x-model="editor.email" :disabled="editor.mode === 'edit'" maxlength="255" required class="input disabled:opacity-60" :class="fe('email') && 'input-error'">
                        <p class="field-error" x-show="fe('email')" x-text="fe('email')"></p>
                    </div>
                </div>

                <div>
                    <p class="label">İzinler</p>
                    <div class="space-y-2">
                        <template x-for="p in permissionDefs" :key="p.key">
                            <label class="flex items-start gap-2 text-sm">
                                <input type="checkbox" class="mt-0.5 h-4 w-4 rounded border-slate-300" :value="p.key" x-model="editor.permissions">
                                <span><span class="font-medium" x-text="p.label"></span><span class="block text-xs text-slate-500 dark:text-slate-400" x-text="p.hint"></span></span>
                            </label>
                        </template>
                    </div>
                    <p class="field-error" x-show="fe('permissions')" x-text="fe('permissions')"></p>
                </div>

                <div>
                    <p class="label">Atanacağı otoparklar</p>
                    <div class="space-y-1.5">
                        <template x-for="l in lots" :key="l.id">
                            <label class="flex items-center gap-2 text-sm">
                                <input type="checkbox" class="h-4 w-4 rounded border-slate-300" :value="l.id" x-model="editor.lots">
                                <span x-text="l.name"></span>
                            </label>
                        </template>
                        <p x-show="lots.length === 0" class="text-xs text-slate-500 dark:text-slate-400">Önce bir otopark ekleyin.</p>
                    </div>
                    <p class="field-error" x-show="fe('parking_lot_ids')" x-text="fe('parking_lot_ids')"></p>
                </div>

                <p x-show="editor.mode === 'create'" class="text-xs text-slate-500 dark:text-slate-400">Kaydedince bir aktivasyon kodu üretilir. Personel, bu kodla kendi parolasını belirler; kod 72 saat geçerlidir.</p>

                <div class="flex justify-end gap-2">
                    <button type="button" class="btn btn-secondary" @click="editor.open = false">Vazgeç</button>
                    <button type="submit" class="btn btn-primary" :disabled="editor.busy" x-text="editor.busy ? 'Kaydediliyor…' : (editor.mode === 'create' ? 'Personeli ekle' : 'Kaydet')"></button>
                </div>
            </form>
        </x-modal>

        {{-- Aktivasyon kodu (bir kez gösterilir) --}}
        <x-modal show="result" title="Aktivasyon kodu" max="max-w-lg" close="result = null">
            <template x-if="result">
                <div class="mt-3">
                    <p class="text-sm text-slate-600 dark:text-slate-300"><span class="font-medium" x-text="result.name"></span> (<span x-text="result.email"></span>) için kod hazır.</p>

                    <div class="alert-warning mt-4">Kod yalnızca şimdi gösterilir. Personele güvenli bir kanaldan iletin. <span x-text="result.hours"></span> saat geçerlidir ve bir kez kullanılabilir. Kaybolursa “Aktivasyon kodu” ile yenisi üretilir.</div>

                    <label class="label mt-4">Aktivasyon kodu</label>
                    <div class="flex gap-2">
                        <code class="input select-all break-all font-mono" x-text="result.code"></code>
                        <button type="button" class="btn btn-secondary shrink-0" @click="copy('code', result.code)" x-text="copied === 'code' ? 'Kopyalandı' : 'Kopyala'"></button>
                    </div>

                    <label class="label mt-4">Aktivasyon sayfası</label>
                    <div class="flex gap-2">
                        <code class="input select-all break-all font-mono text-xs" x-text="result.link"></code>
                        <button type="button" class="btn btn-secondary shrink-0" @click="copy('link', result.link)" x-text="copied === 'link' ? 'Kopyalandı' : 'Kopyala'"></button>
                    </div>

                    <div class="mt-6 flex justify-end">
                        <button type="button" class="btn btn-primary" @click="result = null">Kodu not ettim, kapat</button>
                    </div>
                </div>
            </template>
        </x-modal>

        {{-- Devre dışı / etkinleştir --}}
        <x-modal show="toggleTarget" title="Personel durumu" close="toggleTarget = null">
            <template x-if="toggleTarget">
                <div class="mt-3 space-y-4">
                    <p class="text-sm text-slate-600 dark:text-slate-300" x-show="toggleTarget.is_active"><span class="font-medium" x-text="toggleTarget.name"></span> devre dışı bırakılırsa giriş yapamaz ve açık oturumları hemen kapanır. Geçmiş işlem kayıtları silinmez.</p>
                    <p class="text-sm text-slate-600 dark:text-slate-300" x-show="!toggleTarget.is_active"><span class="font-medium" x-text="toggleTarget.name"></span> yeniden etkinleştirilecek ve giriş yapabilecek.</p>
                    <p class="field-error" x-show="toggleError" x-text="toggleError"></p>

                    <div class="flex justify-end gap-2">
                        <button type="button" class="btn btn-secondary" @click="toggleTarget = null">Vazgeç</button>
                        <button type="button" class="btn" :class="toggleTarget.is_active ? 'btn-danger' : 'btn-primary'" :disabled="toggleBusy" @click="toggle()" x-text="toggleBusy ? 'Kaydediliyor…' : (toggleTarget.is_active ? 'Devre dışı bırak' : 'Etkinleştir')"></button>
                    </div>
                </div>
            </template>
        </x-modal>
    </div>
@endsection
