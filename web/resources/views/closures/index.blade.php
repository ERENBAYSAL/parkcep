@extends('layouts.app')

@section('title', 'Saatler ve kapanışlar')
@section('heading', 'Çalışma saatleri ve kapanışlar')

@section('content')
    <div x-data="closuresPage()" class="mx-auto max-w-5xl">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="max-w-2xl text-sm text-slate-500 dark:text-slate-400">Çalışma saatleri dışında ve kapanış aralıklarında yeni rezervasyon alınmaz, araç girişi yapılamaz. İçerideki araçların çıkışı hiçbir zaman engellenmez. Mevcut rezervasyonlar otomatik iptal edilmez.</p>
            @include('partials.lot-picker')
        </div>

        @include('partials.no-lots')

        <div x-show="lotsError" x-cloak class="alert-error mt-4" role="alert" x-text="lotsError"></div>

        <div x-show="lotId !== null" x-cloak>
            <div x-show="notice" x-cloak class="alert-success mt-4 flex items-center justify-between gap-3">
                <span x-text="notice"></span>
                <span class="flex gap-3">
                    <a href="{{ route('reservations.index') }}" class="link text-sm">Rezervasyonlar</a>
                    <button type="button" class="link text-sm" @click="notice = ''">Kapat</button>
                </span>
            </div>

            {{-- Haftalık çalışma saatleri --}}
            <section class="card mt-4 p-5">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 class="font-semibold">Haftalık çalışma saatleri</h2>
                        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Saatler Türkiye saatine göredir. Gece yarısını geçen çalışma için bugün 18:00–00:00, ertesi gün 00:00–06:00 tanımlayın; iki aralık kesintisiz sayılır.</p>
                    </div>
                    <span class="badge" :class="hoursState().open ? 'badge-green' : 'badge-red'" x-text="hoursState().text"></span>
                </div>

                <form @submit.prevent="saveHours(false)" class="mt-4 space-y-4">
                    <div x-show="hours.error" x-cloak class="alert-error" role="alert" x-text="hours.error"></div>
                    <div x-show="hours.ok" x-cloak class="alert-success" x-text="hours.ok"></div>
                    <div x-show="hoursGeneralError()" x-cloak class="alert-error" role="alert" x-text="hoursGeneralError()"></div>

                    <div class="flex flex-wrap gap-6 text-sm">
                        <label class="flex items-center gap-2"><input type="radio" value="always" x-model="hours.mode"> 7/24 açık</label>
                        <label class="flex items-center gap-2"><input type="radio" value="custom" x-model="hours.mode"> Özel saatler</label>
                    </div>

                    <div x-show="hours.mode === 'custom'" x-cloak class="divide-y divide-slate-100 rounded-lg border border-slate-200 dark:divide-slate-800 dark:border-slate-800">
                        <template x-for="(d, i) in hours.days" :key="d.weekday">
                            <div class="flex flex-wrap items-center gap-3 px-4 py-3">
                                <span class="w-28 text-sm font-medium" x-text="d.label"></span>

                                <select x-model="d.status" class="input w-44" :aria-label="d.label + ' durumu'">
                                    <option value="hours">Saat aralığı</option>
                                    <option value="open_24h">24 saat açık</option>
                                    <option value="closed">Kapalı</option>
                                </select>

                                <div x-show="d.status === 'hours'" class="flex items-center gap-2">
                                    <input type="time" step="900" x-model="d.opens_at" class="input w-32" :class="dayErr(i, 'opens_at') && 'input-error'" :aria-label="d.label + ' açılış'">
                                    <span class="text-slate-500 dark:text-slate-400">–</span>
                                    <input type="time" step="900" x-model="d.closes_at" class="input w-32" :class="dayErr(i, 'closes_at') && 'input-error'" :aria-label="d.label + ' kapanış'">
                                </div>

                                <p class="field-error basis-full" x-show="dayErr(i, 'opens_at') || dayErr(i, 'closes_at') || dayErr(i, 'status')" x-text="dayErr(i, 'opens_at') || dayErr(i, 'closes_at') || dayErr(i, 'status')"></p>
                            </div>
                        </template>
                    </div>

                    {{-- Çakışma uyarısı --}}
                    <div x-show="hours.conflict" x-cloak class="alert-warning">
                        <template x-if="hours.conflict">
                            <div>
                                <p class="font-medium">Bu saatlerle çakışan <span x-text="hours.conflict.count"></span> rezervasyon var</p>
                                <p class="mt-1">Kaydederseniz bu rezervasyonlar <b>otomatik iptal edilmez</b>; müşterilerle ayrıca ilgilenmeniz gerekir.</p>

                                <ul class="mt-3 max-h-48 divide-y divide-amber-200/60 overflow-y-auto text-xs dark:divide-amber-500/20">
                                    <template x-for="r in hours.conflict.items" :key="r.id">
                                        <li class="flex justify-between gap-3 py-1.5">
                                            <span><span class="font-medium" x-text="r.customer ? r.customer.name : 'Müşteri'"></span> · <span class="plate" x-text="plate(r.vehicle.plate)"></span></span>
                                            <span x-text="when(r.starts_at) + ' → ' + time(r.ends_at)"></span>
                                        </li>
                                    </template>
                                </ul>

                                <p x-show="hours.conflict.count > hours.conflict.items.length" class="mt-2 text-xs" x-text="'İlk ' + hours.conflict.items.length + ' kayıt gösteriliyor.'"></p>
                            </div>
                        </template>
                    </div>

                    <div class="flex flex-wrap items-center justify-end gap-2">
                        <button type="button" x-show="hours.mode === 'custom'" x-cloak class="btn btn-secondary" @click="copyMonday()">Pazartesiyi hafta içine uygula</button>
                        <button type="button" x-show="hours.conflict" x-cloak class="btn btn-danger" :disabled="hours.busy" @click="saveHours(true)">Yine de kaydet</button>
                        <button type="submit" x-show="!hours.conflict" class="btn btn-primary" :disabled="hours.busy" x-text="hours.busy ? 'Kontrol ediliyor…' : 'Saatleri kaydet'"></button>
                    </div>
                </form>
            </section>

            {{-- Geçici kapanışlar --}}
            <div class="mt-6 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="font-semibold">Geçici kapanışlar</h2>
                    <p class="text-xs text-slate-500 dark:text-slate-400">Bakım, etkinlik gibi tarih aralıkları. Haftalık saatlerin üstüne uygulanır.</p>
                </div>

                <button type="button" class="btn btn-primary" @click="openCreate()"><x-icon name="plus" size="h-4 w-4" /> Yeni kapanış</button>
            </div>

            <div class="mt-3 flex gap-1">
                <button type="button" @click="setScope('upcoming')" :class="scope === 'upcoming' ? 'bg-indigo-50 text-indigo-700 dark:bg-indigo-500/10 dark:text-indigo-300' : 'text-slate-500 hover:text-slate-700 dark:text-slate-400 dark:hover:text-slate-200'" class="rounded-lg px-3 py-1.5 text-sm font-medium">Yaklaşan ve aktif</button>
                <button type="button" @click="setScope('all')" :class="scope === 'all' ? 'bg-indigo-50 text-indigo-700 dark:bg-indigo-500/10 dark:text-indigo-300' : 'text-slate-500 hover:text-slate-700 dark:text-slate-400 dark:hover:text-slate-200'" class="rounded-lg px-3 py-1.5 text-sm font-medium">Tümü</button>
            </div>

            <div x-show="error" x-cloak class="alert-error mt-4" role="alert" x-text="error"></div>

            <div class="card mt-4 overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead class="bg-slate-50 text-left text-xs text-slate-500 dark:bg-slate-900/60 dark:text-slate-400">
                            <tr>
                                <th scope="col" class="px-5 py-3 font-medium">Başlangıç</th>
                                <th scope="col" class="px-5 py-3 font-medium">Bitiş</th>
                                <th scope="col" class="px-5 py-3 font-medium">Neden</th>
                                <th scope="col" class="px-5 py-3 font-medium">Oluşturan</th>
                                <th scope="col" class="px-5 py-3 font-medium">Durum</th>
                                <th scope="col" class="cell-actions px-5 py-3 text-right font-medium">İşlem</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            <template x-if="loading">
                                <tr><td colspan="6" class="px-5 py-10 text-center text-slate-500 dark:text-slate-400">Yükleniyor…</td></tr>
                            </template>

                            <template x-for="c in rows" :key="c.id">
                                <tr>
                                    <td class="whitespace-nowrap px-5 py-3 font-medium" x-text="when(c.starts_at)"></td>
                                    <td class="whitespace-nowrap px-5 py-3 font-medium" x-text="when(c.ends_at)"></td>
                                    <td class="px-5 py-3 text-slate-500 dark:text-slate-400" x-text="c.reason || '—'"></td>
                                    <td class="px-5 py-3" x-text="c.created_by ? c.created_by.name : '—'"></td>
                                    <td class="px-5 py-3"><span class="badge" :class="statusOf(c).cls" x-text="statusOf(c).label"></span></td>
                                    <td class="cell-actions whitespace-nowrap px-5 py-3 text-right">
                                        <button type="button" x-show="canCancel(c)" x-cloak class="text-sm font-medium text-red-600 hover:text-red-500 dark:text-red-400" @click="openCancel(c)">İptal et</button>
                                    </td>
                                </tr>
                            </template>

                            <template x-if="!loading && !error && rows.length === 0">
                                <tr><td colspan="6" class="px-5 py-10 text-center text-slate-500 dark:text-slate-400" x-text="scope === 'upcoming' ? 'Yaklaşan veya aktif kapanış yok.' : 'Hiç kapanış kaydı yok.'"></td></tr>
                            </template>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        {{-- Yeni kapanış --}}
        <x-modal show="createOpen" title="Yeni kapanış" max="max-w-lg">
            <form @submit.prevent="create(false)" class="mt-4 space-y-4">
                <div x-show="formError" x-cloak class="alert-error" role="alert" x-text="formError"></div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="k-start" class="label">Başlangıç</label>
                        <input id="k-start" type="datetime-local" x-model="form.starts_at" required class="input" :class="err('starts_at') && 'input-error'">
                        <p class="field-error" x-show="err('starts_at')" x-text="err('starts_at')"></p>
                    </div>
                    <div>
                        <label for="k-end" class="label">Bitiş</label>
                        <input id="k-end" type="datetime-local" x-model="form.ends_at" required class="input" :class="err('ends_at') && 'input-error'">
                        <p class="field-error" x-show="err('ends_at')" x-text="err('ends_at')"></p>
                    </div>
                </div>

                <div>
                    <label for="k-reason" class="label">Neden <span class="font-normal text-slate-500 dark:text-slate-400">(ops.)</span></label>
                    <input id="k-reason" type="text" x-model="form.reason" maxlength="255" placeholder="Örn. bakım çalışması" class="input" :class="err('reason') && 'input-error'">
                    <p class="field-error" x-show="err('reason')" x-text="err('reason')"></p>
                </div>

                {{-- Çakışma uyarısı --}}
                <div x-show="conflict" x-cloak class="alert-warning">
                    <template x-if="conflict">
                        <div>
                            <p class="font-medium">Bu aralıkta <span x-text="conflict.count"></span> rezervasyon var</p>
                            <p class="mt-1">Kapanışı oluşturursanız bu rezervasyonlar <b>otomatik iptal edilmez</b>; müşterilerle ayrıca ilgilenmeniz gerekir.</p>

                            <ul class="mt-3 max-h-48 divide-y divide-amber-200/60 overflow-y-auto text-xs dark:divide-amber-500/20">
                                <template x-for="r in conflict.items" :key="r.id">
                                    <li class="flex justify-between gap-3 py-1.5">
                                        <span><span class="font-medium" x-text="r.customer ? r.customer.name : 'Müşteri'"></span> · <span class="plate" x-text="plate(r.vehicle.plate)"></span></span>
                                        <span x-text="when(r.starts_at) + ' → ' + time(r.ends_at)"></span>
                                    </li>
                                </template>
                            </ul>

                            <p x-show="conflict.count > conflict.items.length" class="mt-2 text-xs" x-text="'İlk ' + conflict.items.length + ' kayıt gösteriliyor.'"></p>
                        </div>
                    </template>
                </div>

                <div class="flex justify-end gap-2">
                    <button type="button" class="btn btn-secondary" @click="createOpen = false">Vazgeç</button>
                    <button type="button" x-show="conflict" x-cloak class="btn btn-danger" :disabled="saving" @click="create(true)">Yine de kapanışı oluştur</button>
                    <button type="submit" x-show="!conflict" class="btn btn-primary" :disabled="saving" x-text="saving ? 'Kontrol ediliyor…' : 'Kapanışı oluştur'"></button>
                </div>
            </form>
        </x-modal>

        {{-- İptal --}}
        <x-modal show="cancelTarget" title="Kapanışı iptal et" close="cancelTarget = null">
            <template x-if="cancelTarget">
                <div class="mt-4 space-y-4">
                    <p class="text-sm text-slate-600 dark:text-slate-300"><span x-text="when(cancelTarget.starts_at) + ' → ' + when(cancelTarget.ends_at)"></span> aralığındaki kapanış iptal edilecek ve otopark yeniden rezervasyona açılacak. Kayıt silinmez, iptal edilmiş olarak saklanır.</p>
                    <p class="field-error" x-show="cancelError" x-text="cancelError"></p>

                    <div class="flex justify-end gap-2">
                        <button type="button" class="btn btn-secondary" @click="cancelTarget = null">Vazgeç</button>
                        <button type="button" class="btn btn-danger" :disabled="cancelBusy" @click="submitCancel()" x-text="cancelBusy ? 'İptal ediliyor…' : 'Kapanışı iptal et'"></button>
                    </div>
                </div>
            </template>
        </x-modal>
    </div>
@endsection
