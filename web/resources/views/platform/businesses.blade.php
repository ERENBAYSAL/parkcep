@extends('layouts.app')

@section('title', 'İşletmeler')
@section('heading', 'İşletmeler')

@section('content')
    <div x-data="businessesPage()" class="mx-auto max-w-6xl">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="text-sm text-slate-500 dark:text-slate-400">
                Sisteme kayıtlı otopark işletmeleri.
                <span x-show="!loading && !error" x-cloak x-text="meta.total + ' kayıt'"></span>
            </p>
            <button type="button" class="btn btn-primary" @click="openCreate()">Yeni işletme</button>
        </div>

        <div x-show="error" x-cloak class="alert-error mt-4" role="alert">
            <span x-text="error"></span>
            <button type="button" class="link ml-2" @click="load(meta.current_page)">Tekrar dene</button>
        </div>

        <div class="card mt-4 overflow-hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm dark:divide-slate-800">
                    <thead class="bg-slate-50 text-left text-xs text-slate-500 dark:bg-slate-900/60 dark:text-slate-400">
                        <tr>
                            <th scope="col" class="px-4 py-3 font-medium">İşletme</th>
                            <th scope="col" class="px-4 py-3 font-medium">Kısa ad</th>
                            <th scope="col" class="px-4 py-3 font-medium">Durum</th>
                            <th scope="col" class="px-4 py-3 font-medium">Oluşturulma</th>
                            <th scope="col" class="cell-actions px-4 py-3 text-right font-medium">İşlem</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 dark:divide-slate-800">
                        <template x-if="loading">
                            <tr><td colspan="5" class="px-4 py-10 text-center text-slate-500 dark:text-slate-400">Yükleniyor…</td></tr>
                        </template>

                        <template x-if="!loading && !error && items.length === 0">
                            <tr><td colspan="5" class="px-4 py-10 text-center text-slate-500 dark:text-slate-400">Henüz işletme yok. “Yeni işletme” ile ilkini ekleyin.</td></tr>
                        </template>

                        <template x-for="b in items" :key="b.id">
                            <tr>
                                <td class="px-4 py-3 font-medium" x-text="b.name"></td>
                                <td class="px-4 py-3 font-mono text-xs text-slate-500 dark:text-slate-400" x-text="b.slug"></td>
                                <td class="px-4 py-3">
                                    <span class="badge" :class="statusOf(b.status).cls" x-text="statusOf(b.status).label"></span>
                                </td>
                                <td class="px-4 py-3 text-slate-500 dark:text-slate-400" x-text="fmt(b.created_at)"></td>
                                <td class="cell-actions whitespace-nowrap px-4 py-3 text-right">
                                    <button type="button" class="link mr-3 text-sm" @click="$dispatch('open-business-summary', b)">Ayrıntı</button>
                                    <button type="button" class="link mr-3 text-sm" @click="$dispatch('open-admins', b)">Yöneticiler</button>
                                    <button type="button" class="link text-sm" @click="askToggle(b)" x-text="b.status === 'active' ? 'Devre dışı bırak' : 'Etkinleştir'"></button>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

            <div x-show="meta.last_page > 1" x-cloak class="flex items-center justify-between border-t border-slate-200 px-4 py-3 text-sm dark:border-slate-800">
                <span class="text-slate-500 dark:text-slate-400" x-text="'Sayfa ' + meta.current_page + ' / ' + meta.last_page"></span>
                <div class="flex gap-2">
                    <button type="button" class="btn btn-secondary px-3 py-1.5" :disabled="meta.current_page <= 1 || loading" @click="load(meta.current_page - 1)">Önceki</button>
                    <button type="button" class="btn btn-secondary px-3 py-1.5" :disabled="meta.current_page >= meta.last_page || loading" @click="load(meta.current_page + 1)">Sonraki</button>
                </div>
            </div>
        </div>

        @include('platform.partials.business-summary')

        {{-- Yeni işletme --}}
        <x-modal show="createOpen" title="Yeni işletme" max="max-w-lg">
            <form @submit.prevent="create()" class="mt-4 space-y-4">
                <div x-show="formError" x-cloak class="alert-error" role="alert" x-text="formError"></div>

                <div>
                    <label for="b-name" class="label">İşletme adı</label>
                    <input id="b-name" type="text" x-ref="name" x-model="form.name" maxlength="150" required class="input" :class="err('name') && 'input-error'">
                    <p class="field-error" x-show="err('name')" x-text="err('name')"></p>
                </div>

                <div>
                    <label for="b-admin-name" class="label">Yönetici adı</label>
                    <input id="b-admin-name" type="text" x-model="form.admin_name" maxlength="150" required class="input" :class="err('admin_name') && 'input-error'">
                    <p class="field-error" x-show="err('admin_name')" x-text="err('admin_name')"></p>
                </div>

                <div>
                    <label for="b-admin-email" class="label">Yönetici e-postası</label>
                    <input id="b-admin-email" type="email" x-model="form.admin_email" maxlength="255" required class="input" :class="err('admin_email') && 'input-error'">
                    <p class="field-error" x-show="err('admin_email')" x-text="err('admin_email')"></p>
                </div>

                <p class="text-xs text-slate-500 dark:text-slate-400">İşletmenin ilk yöneticisi için bir hesap oluşturulur. Yönetici, size verilen aktivasyon koduyla kendi parolasını belirler.</p>

                <div class="flex justify-end gap-2">
                    <button type="button" class="btn btn-secondary" @click="createOpen = false">Vazgeç</button>
                    <button type="submit" class="btn btn-primary" :disabled="saving" x-text="saving ? 'Oluşturuluyor…' : 'Oluştur'"></button>
                </div>
            </form>
        </x-modal>

        {{-- Aktivasyon kodu (bir kez gösterilir) --}}
        <x-modal show="result" title="İşletme oluşturuldu" max="max-w-lg" close="result = null">
            <template x-if="result">
                <div class="mt-3">
                    <p class="text-sm text-slate-600 dark:text-slate-300">
                        <span class="font-medium" x-text="result.business"></span> için
                        <span class="font-medium" x-text="result.adminName"></span> (<span x-text="result.email"></span>) hesabı açıldı.
                    </p>

                    <div class="alert-warning mt-4">Aktivasyon kodu yalnızca şimdi gösterilir. Yöneticiye güvenli bir kanaldan iletin. Kod <span x-text="result.hours"></span> saat geçerlidir ve bir kez kullanılabilir.</div>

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

        {{-- Aktif / devre dışı onayı --}}
        <x-modal show="confirm" title="İşletme durumu" close="confirm = null">
            <template x-if="confirm">
                <div class="mt-3">
                    <p class="text-sm text-slate-600 dark:text-slate-300" x-show="confirm.to === 'disabled'">
                        <span class="font-medium" x-text="confirm.business.name"></span> devre dışı bırakılırsa tüm yöneticileri ve personeli giriş yapamaz, açık oturumları kullanılamaz hâle gelir. Geçmiş operasyon ve finans kayıtları silinmez.
                    </p>
                    <p class="text-sm text-slate-600 dark:text-slate-300" x-show="confirm.to === 'active'">
                        <span class="font-medium" x-text="confirm.business.name"></span> yeniden etkinleştirilecek ve kullanıcıları tekrar giriş yapabilecek.
                    </p>

                    <p class="field-error" x-show="toggleError" x-text="toggleError"></p>

                    <div class="mt-6 flex justify-end gap-2">
                        <button type="button" class="btn btn-secondary" @click="confirm = null">Vazgeç</button>
                        <button type="button" class="btn" :class="confirm.to === 'active' ? 'btn-primary' : 'btn-danger'" :disabled="toggling" @click="toggle()" x-text="toggling ? 'Kaydediliyor…' : (confirm.to === 'disabled' ? 'Devre dışı bırak' : 'Etkinleştir')"></button>
                    </div>
                </div>
            </template>
        </x-modal>

        {{-- İşletme yöneticileri: 2FA sıfırlama ve aktivasyon kodu --}}
        <div x-data="businessAdmins()" @open-admins.window="show($event.detail)">
            <x-modal show="open" title="İşletme yöneticileri" max="max-w-2xl">
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400" x-text="target ? target.name : ''"></p>

                <div x-show="info" x-cloak class="alert-success mt-4" x-text="info"></div>
                <div x-show="listError" x-cloak class="alert-error mt-4" role="alert" x-text="listError"></div>

                <p x-show="listLoading" class="mt-4 text-sm text-slate-500 dark:text-slate-400">Yükleniyor…</p>

                <ul class="mt-4 divide-y divide-slate-100 rounded-lg border border-slate-200 dark:divide-slate-800 dark:border-slate-800">
                    <template x-for="a in list" :key="a.id">
                        <li class="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
                            <div class="min-w-0">
                                <p class="font-medium" x-text="a.name"></p>
                                <p class="text-xs text-slate-500 dark:text-slate-400" x-text="a.email"></p>
                                <div class="mt-1 flex flex-wrap gap-1.5">
                                    <span class="badge" :class="statusOf(a).cls" x-text="statusOf(a).label"></span>
                                    <span class="badge" :class="a.two_factor_enabled ? 'badge-green' : 'badge-gray'" x-text="a.two_factor_enabled ? '2FA kurulu' : '2FA kurulmamış'"></span>
                                </div>
                            </div>

                            <div class="flex gap-3 text-sm">
                                <button type="button" x-show="a.two_factor_enabled" x-cloak class="font-medium text-red-600 hover:text-red-500 dark:text-red-400" @click="askReset(a)">2FA’yı sıfırla</button>
                                <button type="button" x-show="!a.activated" x-cloak class="link" @click="reissue(a)">Aktivasyon kodu üret</button>
                            </div>
                        </li>
                    </template>

                    <li x-show="!listLoading && list.length === 0 && !listError" x-cloak class="px-4 py-6 text-center text-sm text-slate-500 dark:text-slate-400">Bu işletmenin yönetici hesabı yok.</li>
                </ul>

                <div class="mt-6 flex justify-end">
                    <button type="button" class="btn btn-secondary" @click="open = false">Kapat</button>
                </div>
            </x-modal>

            <x-modal show="confirmAdmin" title="İki aşamalı doğrulamayı sıfırla" close="confirmAdmin = null">
                <template x-if="confirmAdmin">
                    <div class="mt-3">
                        <p class="text-sm text-slate-600 dark:text-slate-300"><span class="font-medium" x-text="confirmAdmin.name"></span> hesabının iki aşamalı doğrulaması kaldırılacak; mevcut kurtarma kodları geçersiz olacak ve açık oturumları hemen kapanacak. Yönetici bir sonraki girişte kurulumu yeniden yapar.</p>
                        <p class="mt-2 text-xs text-slate-500 dark:text-slate-400">Yalnızca hesabın sahibinden geldiğinden emin olduğunuz bir istek için kullanın. İşlem denetim kaydına yazılır.</p>

                        <div class="mt-6 flex justify-end gap-2">
                            <button type="button" class="btn btn-secondary" @click="confirmAdmin = null">Vazgeç</button>
                            <button type="button" class="btn btn-danger" :disabled="working" @click="resetTwoFactor()" x-text="working ? 'Sıfırlanıyor…' : 'Sıfırla'"></button>
                        </div>
                    </div>
                </template>
            </x-modal>

            <x-modal show="code" title="Aktivasyon kodu" max="max-w-lg" close="code = null">
                <template x-if="code">
                    <div class="mt-3">
                        <p class="text-sm text-slate-600 dark:text-slate-300"><span class="font-medium" x-text="code.name"></span> (<span x-text="code.email"></span>) için yeni kod üretildi; önceki kullanılmamış kod geçersiz oldu.</p>

                        <div class="alert-warning mt-4">Kod yalnızca şimdi gösterilir. <span x-text="code.hours"></span> saat geçerlidir ve bir kez kullanılabilir.</div>

                        <label class="label mt-4">Aktivasyon kodu</label>
                        <div class="flex gap-2">
                            <code class="input select-all break-all font-mono" x-text="code.value"></code>
                            <button type="button" class="btn btn-secondary shrink-0" @click="copy('code', code.value)" x-text="codeCopied === 'code' ? 'Kopyalandı' : 'Kopyala'"></button>
                        </div>

                        <label class="label mt-4">Aktivasyon sayfası</label>
                        <div class="flex gap-2">
                            <code class="input select-all break-all font-mono text-xs" x-text="code.link"></code>
                            <button type="button" class="btn btn-secondary shrink-0" @click="copy('link', code.link)" x-text="codeCopied === 'link' ? 'Kopyalandı' : 'Kopyala'"></button>
                        </div>

                        <div class="mt-6 flex justify-end">
                            <button type="button" class="btn btn-primary" @click="code = null">Kodu not ettim, kapat</button>
                        </div>
                    </div>
                </template>
            </x-modal>
        </div>
    </div>
@endsection
