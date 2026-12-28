@extends('layouts.app')

@section('title', 'Tarifeler')
@section('heading', 'Tarifeler')

@section('content')
    @php($canManage = auth()->user()->isBusinessAdmin())

    <div x-data="tariffsPage(@js($canManage))" class="mx-auto max-w-6xl">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="max-w-2xl text-sm text-slate-500 dark:text-slate-400">Tarifeler değiştirilmez; her değişiklik yeni bir sürüm olarak eklenir. Çalışan işlemler, girişte geçerli olan tarifeyle ücretlendirilir.</p>
            @include('partials.lot-picker')
        </div>

        @include('partials.no-lots')

        <div x-show="lotsError" x-cloak class="alert-error mt-4" role="alert" x-text="lotsError"></div>

        <div x-show="lotId !== null" x-cloak>
            <div x-show="error" x-cloak class="alert-error mt-4" role="alert">
                <span x-text="error"></span>
                <button type="button" class="link ml-2" @click="load()">Tekrar dene</button>
            </div>

            <div class="mt-5 grid gap-4 lg:grid-cols-3">
                {{-- Geçerli tarife --}}
                <section class="card p-5 lg:col-span-2">
                    <div class="flex items-center justify-between gap-3">
                        <h2 class="font-semibold">Geçerli tarife</h2>
                        @if ($canManage)
                            <button type="button" class="btn btn-primary px-3 py-1.5" @click="openCreate()">
                                <x-icon name="plus" size="h-4 w-4" /> Yeni tarife
                            </button>
                        @endif
                    </div>

                    <div x-show="loading" class="mt-4 h-28 animate-pulse rounded-lg bg-slate-100 dark:bg-slate-800"></div>

                    <div x-show="!loading && !cur" x-cloak class="alert-warning mt-4">
                        Bu otopark için geçerli bir tarife yok. Tarife tanımlanmadan araç girişi yapılamaz ve rezervasyonlarda tahmini ücret gösterilmez.
                    </div>

                    <template x-if="cur">
                        <div class="mt-4">
                            <div class="flex flex-wrap items-baseline gap-3">
                                <span class="text-3xl font-semibold" x-text="rate(cur)"></span>
                                <span class="badge badge-gray" x-text="modelLabel(cur) + ' ücretlendirme'"></span>
                            </div>

                            <dl class="mt-5 grid gap-4 text-sm sm:grid-cols-2">
                                <div>
                                    <dt class="text-slate-500 dark:text-slate-400">Ücretsiz süre</dt>
                                    <dd class="mt-0.5 font-medium" x-text="cur.free_minutes > 0 ? cur.free_minutes + ' dakika' : 'Yok'"></dd>
                                </div>
                                <div>
                                    <dt class="text-slate-500 dark:text-slate-400">Günlük üst limit (24 saatlik dönem başına)</dt>
                                    <dd class="mt-0.5 font-medium" x-text="cur.display.daily_cap || 'Yok'"></dd>
                                </div>
                                <div>
                                    <dt class="text-slate-500 dark:text-slate-400">Abonelik fiyatları (günlük · haftalık · aylık)</dt>
                                    <dd class="mt-0.5 font-medium" x-text="subscriptions(cur)"></dd>
                                </div>
                                <div>
                                    <dt class="text-slate-500 dark:text-slate-400">Geçerlilik başlangıcı</dt>
                                    <dd class="mt-0.5 font-medium" x-text="when(cur.effective_from)"></dd>
                                </div>
                            </dl>
                        </div>
                    </template>
                </section>

                {{-- Ücret önizleme --}}
                <section class="card p-5">
                    <h2 class="font-semibold">Ücret önizleme</h2>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Geçerli tarifeye göre, verilen park süresi için ücret. Kayıt oluşturmaz.</p>

                    <form @submit.prevent="runPreview()" class="mt-4 flex items-end gap-2">
                        <div class="flex-1">
                            <label for="pv-min" class="label">Süre (dakika)</label>
                            <input id="pv-min" type="number" min="1" x-model="previewMinutes" class="input">
                        </div>
                        <button type="submit" class="btn btn-secondary" :disabled="previewBusy || !cur">Hesapla</button>
                    </form>

                    <p class="field-error" x-show="previewError" x-text="previewError"></p>

                    <template x-if="preview">
                        <div class="mt-4">
                            <p class="text-3xl font-semibold" x-text="preview.formatted"></p>
                            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400" x-text="preview.breakdown.free_seconds_applied > 0 ? Math.round(preview.breakdown.free_seconds_applied / 60) + ' dakika ücretsiz süre düşüldü.' : ''"></p>

                            <ul x-show="preview.breakdown.periods.length > 1 || preview.breakdown.periods.some(p => p.capped)" class="mt-3 space-y-1 text-xs text-slate-600 dark:text-slate-300">
                                <template x-for="p in preview.breakdown.periods" :key="p.index">
                                    <li class="flex justify-between gap-3">
                                        <span x-text="(p.index + 1) + '. 24 saatlik dönem'"></span>
                                        <span><b x-text="money(p.charged_kurus)"></b><span x-show="p.capped" class="text-amber-600 dark:text-amber-400"> (üst limit)</span></span>
                                    </li>
                                </template>
                            </ul>
                        </div>
                    </template>
                </section>
            </div>

            {{-- Sürüm geçmişi --}}
            <section class="card mt-4 overflow-hidden">
                <div class="px-5 py-4">
                    <h2 class="font-semibold">Sürüm geçmişi</h2>
                </div>

                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead class="bg-slate-50 text-left text-xs text-slate-500 dark:bg-slate-900/60 dark:text-slate-400">
                            <tr>
                                <th scope="col" class="px-3 first:pl-5 py-2.5 font-medium">Geçerlilik</th>
                                <th scope="col" class="px-3 first:pl-5 py-2.5 font-medium">Model</th>
                                <th scope="col" class="px-3 first:pl-5 py-2.5 font-medium">Ücret</th>
                                <th scope="col" class="px-3 first:pl-5 py-2.5 font-medium">Ücretsiz süre</th>
                                <th scope="col" class="px-3 first:pl-5 py-2.5 font-medium">Üst limit</th>
                                <th scope="col" class="px-3 first:pl-5 py-2.5 font-medium">Abonelik (g · h · a)</th>
                                <th scope="col" class="px-3 first:pl-5 py-2.5 font-medium">Durum</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            <template x-for="t in tariffs" :key="t.id">
                                <tr>
                                    <td class="whitespace-nowrap px-3 first:pl-5 py-3" x-text="when(t.effective_from)"></td>
                                    <td class="px-3 first:pl-5 py-3" x-text="modelLabel(t)"></td>
                                    <td class="whitespace-nowrap px-3 first:pl-5 py-3 font-medium" x-text="rate(t)"></td>
                                    <td class="px-3 first:pl-5 py-3" x-text="t.free_minutes > 0 ? t.free_minutes + ' dk' : '—'"></td>
                                    <td class="whitespace-nowrap px-3 first:pl-5 py-3" x-text="t.display.daily_cap || '—'"></td>
                                    <td class="whitespace-nowrap px-3 first:pl-5 py-3 text-slate-500 dark:text-slate-400" x-text="subscriptions(t)"></td>
                                    <td class="px-3 first:pl-5 py-3"><span class="badge" :class="status(t).cls" x-text="status(t).label"></span></td>
                                </tr>
                            </template>
                            <template x-if="!loading && tariffs.length === 0">
                                <tr><td colspan="7" class="px-5 py-10 text-center text-slate-500 dark:text-slate-400">Henüz tarife tanımlanmamış.</td></tr>
                            </template>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>

        @if ($canManage)
            <x-modal show="createOpen" title="Yeni tarife sürümü" max="max-w-xl">
                <form @submit.prevent="create()" class="mt-4 space-y-4">
                    <div x-show="formError" x-cloak class="alert-error" role="alert" x-text="formError"></div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="t-model" class="label">Ücretlendirme modeli</label>
                            <select id="t-model" x-model="form.model" class="input">
                                <option value="hourly">Saatlik</option>
                                <option value="daily">Günlük</option>
                            </select>
                            <p class="field-error" x-show="err('model')" x-text="err('model')"></p>
                        </div>

                        <div>
                            <label for="t-rate" class="label" x-text="form.model === 'daily' ? 'Günlük ücret (TL)' : 'Saatlik ücret (TL)'"></label>
                            <input id="t-rate" type="text" inputmode="decimal" x-ref="rate" x-model="form.rate" placeholder="60,00" class="input" :class="err('rate') && 'input-error'">
                            <p class="field-error" x-show="err('rate')" x-text="err('rate')"></p>
                        </div>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="t-free" class="label">Ücretsiz süre (dakika)</label>
                            <input id="t-free" type="number" min="0" max="1440" x-model="form.free" class="input" :class="err('free') && 'input-error'">
                            <p class="field-error" x-show="err('free')" x-text="err('free')"></p>
                        </div>

                        <div x-show="form.model === 'hourly'">
                            <label for="t-cap" class="label">Günlük üst limit (TL) <span class="font-normal text-slate-500 dark:text-slate-400">(ops.)</span></label>
                            <input id="t-cap" type="text" inputmode="decimal" x-model="form.cap" placeholder="400,00" class="input" :class="err('cap') && 'input-error'">
                            <p class="field-error" x-show="err('cap')" x-text="err('cap')"></p>
                        </div>
                    </div>

                    <div>
                        <p class="label">Abonelik fiyatları (TL) <span class="font-normal text-slate-500 dark:text-slate-400">(ops.)</span></p>
                        <div class="grid gap-3 sm:grid-cols-3">
                            <div>
                                <input type="text" inputmode="decimal" x-model="form.subDaily" placeholder="Günlük" aria-label="Günlük abonelik" class="input" :class="err('subDaily') && 'input-error'">
                                <p class="field-error" x-show="err('subDaily')" x-text="err('subDaily')"></p>
                            </div>
                            <div>
                                <input type="text" inputmode="decimal" x-model="form.subWeekly" placeholder="Haftalık" aria-label="Haftalık abonelik" class="input" :class="err('subWeekly') && 'input-error'">
                                <p class="field-error" x-show="err('subWeekly')" x-text="err('subWeekly')"></p>
                            </div>
                            <div>
                                <input type="text" inputmode="decimal" x-model="form.subMonthly" placeholder="Aylık" aria-label="Aylık abonelik" class="input" :class="err('subMonthly') && 'input-error'">
                                <p class="field-error" x-show="err('subMonthly')" x-text="err('subMonthly')"></p>
                            </div>
                        </div>
                    </div>

                    <div>
                        <label for="t-eff" class="label">Geçerlilik başlangıcı <span class="font-normal text-slate-500 dark:text-slate-400">(ops.)</span></label>
                        <input id="t-eff" type="datetime-local" x-model="form.effective" class="input" :class="err('effective') && 'input-error'">
                        <p class="field-error" x-show="err('effective')" x-text="err('effective')"></p>
                        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Boş bırakırsanız hemen geçerli olur. Geçmişe dönük tarife oluşturulamaz; en fazla 365 gün sonrasına planlanabilir.</p>
                    </div>

                    <div class="flex justify-end gap-2">
                        <button type="button" class="btn btn-secondary" @click="createOpen = false">Vazgeç</button>
                        <button type="submit" class="btn btn-primary" :disabled="saving" x-text="saving ? 'Kaydediliyor…' : 'Tarifeyi ekle'"></button>
                    </div>
                </form>
            </x-modal>
        @endif
    </div>
@endsection
