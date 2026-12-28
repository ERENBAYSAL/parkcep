@extends('layouts.app')

@section('title', $lot->name)
@section('heading', $lot->name)

@section('content')
    @php
        $user = auth()->user();
        $canEdit = $user->hasStaffPermission(\App\Enums\StaffPermission::EditSpots);
        $canManage = $user->isBusinessAdmin();
    @endphp

    <div x-data="lotDetail({{ $lot->id }}, @js($canEdit), @js($canManage))" class="mx-auto max-w-6xl">
        <a href="{{ route('parking-lots.index') }}" class="link text-sm">← Otoparklar</a>

        <div class="mt-3 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-xl font-semibold">{{ $lot->name }}</h2>
                <p class="text-sm text-slate-500 dark:text-slate-400">{{ $lot->address ?: 'Adres girilmemiş' }}</p>
            </div>
            <span x-show="lot" x-cloak class="badge" :class="!lot || lot.status !== 'active' ? 'badge-gray' : (lot.closure_now ? 'badge-amber' : 'badge-green')" x-text="!lot || lot.status !== 'active' ? 'Pasif' : (lot.closure_now ? 'Geçici kapalı' : 'Aktif')"></span>
        </div>

        <div class="mt-5 flex gap-1 border-b border-slate-200 dark:border-slate-800">
            <button type="button" @click="tab = 'plan'" :class="tab === 'plan' ? 'border-indigo-600 text-indigo-700 dark:border-indigo-400 dark:text-indigo-300' : 'border-transparent text-slate-500 hover:text-slate-700 dark:text-slate-400 dark:hover:text-slate-200'" class="-mb-px border-b-2 px-4 py-2 text-sm font-medium">Park yeri planı</button>
            <button type="button" x-show="canManage" x-cloak @click="tab = 'settings'" :class="tab === 'settings' ? 'border-indigo-600 text-indigo-700 dark:border-indigo-400 dark:text-indigo-300' : 'border-transparent text-slate-500 hover:text-slate-700 dark:text-slate-400 dark:hover:text-slate-200'" class="-mb-px border-b-2 px-4 py-2 text-sm font-medium">Ayarlar</button>
        </div>

        <div x-show="error" x-cloak class="alert-error mt-4" role="alert">
            <span x-text="error"></span>
            <button type="button" class="link ml-2" @click="load()">Tekrar dene</button>
        </div>

        {{-- ============================ PLAN ============================ --}}
        <div x-show="tab === 'plan'" class="mt-5 grid gap-4 lg:grid-cols-3">
            <section class="card p-5 lg:col-span-2">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex flex-wrap gap-2 text-xs">
                        <template x-for="key in order" :key="key">
                            <span class="inline-flex items-center gap-1.5 rounded-full border border-slate-200 px-2.5 py-1 dark:border-slate-700">
                                <span class="h-2 w-2 rounded-full" :class="dot(key)"></span>
                                <span x-text="label(key)"></span>
                                <b x-text="capacity ? capacity[key] : '—'"></b>
                            </span>
                        </template>
                    </div>

                    <div class="flex flex-wrap gap-2" x-show="canEdit" x-cloak>
                        <button type="button" class="btn btn-secondary px-3 py-1.5" @click="openAdd()"><x-icon name="plus" size="h-4 w-4" /> Park yeri</button>
                        <button type="button" class="btn btn-secondary px-3 py-1.5" @click="openBulk()">Toplu ekle</button>
                        <button type="button" class="btn btn-secondary px-3 py-1.5" @click="$dispatch('open-spot-import')">CSV ile yükle</button>
                    </div>
                </div>

                <p x-show="canEdit && spots.length > 0" x-cloak class="mt-3 text-xs text-slate-500 dark:text-slate-400">Kesik çizgili boş bir kareye tıklayarak o konuma park yeri ekleyebilirsiniz.</p>

                <div x-show="loading" class="mt-6 h-40 animate-pulse rounded-lg bg-slate-100 dark:bg-slate-800"></div>

                <div x-show="!loading && spots.length === 0" x-cloak class="mt-6 rounded-lg border border-dashed border-slate-300 p-8 text-center dark:border-slate-700">
                    <p class="font-medium">Bu otoparkta henüz park yeri yok</p>
                    <p class="mt-1 text-sm text-slate-500 dark:text-slate-400" x-text="canEdit ? '“Toplu ekle” ile örneğin A01–A20 arası park yerlerini tek seferde oluşturabilirsiniz.' : 'Park yerleri yönetici tarafından eklenecek.'"></p>
                </div>

                <div class="lot-floor mt-5" x-show="!loading && cells.length > 0 && spots.length > 0" x-cloak>
                    <div class="lot-rows" :style="{ gridTemplateColumns: 'repeat(' + colCount + ', minmax(2.75rem, 1fr))' }">
                        <template x-for="c in cells" :key="c.key">
                            <button type="button" @click="onCell(c)" :disabled="!c.spot && !canEdit" :title="c.spot ? c.spot.code + ' · ' + label(c.spot.display_status) : ''" :aria-label="c.spot ? 'Park yeri ' + c.spot.code + ', ' + label(c.spot.display_status) : 'Bu konuma park yeri ekle'" class="bay" :class="cellClass(c)">
                                <span x-text="c.spot ? c.spot.code : '+'"></span>
                            </button>
                        </template>
                    </div>
                </div>

                <div x-show="unplaced.length > 0" x-cloak class="mt-4 border-t border-slate-200 pt-4 dark:border-slate-800">
                    <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Planda konumu olmayan park yerleri</p>
                    <div class="lot-floor mt-2 flex flex-wrap gap-2">
                        <template x-for="spot in unplaced" :key="spot.id">
                            <button type="button" @click="select(spot)" class="bay bay-loose" :class="spotClass(spot)" x-text="spot.code"></button>
                        </template>
                    </div>
                </div>
            </section>

            <aside class="card p-5 lg:sticky lg:top-24 lg:self-start">
                <template x-if="!selected">
                    <p class="text-sm text-slate-500 dark:text-slate-400">Ayrıntılar için plandan bir park yeri seçin.</p>
                </template>

                <template x-if="selected">
                    <div>
                        <div class="flex items-center justify-between gap-3">
                            <h3 class="text-2xl font-semibold" x-text="selected.code"></h3>
                            <span class="inline-flex items-center gap-1.5 rounded-full border border-slate-200 px-2.5 py-1 text-xs dark:border-slate-700">
                                <span class="h-2 w-2 rounded-full" :class="dot(selected.display_status)"></span>
                                <span x-text="label(selected.display_status)"></span>
                            </span>
                        </div>

                        <dl class="mt-4 space-y-2 text-sm">
                            <div class="flex justify-between gap-4">
                                <dt class="text-slate-500 dark:text-slate-400">Planda konum</dt>
                                <dd class="font-medium" x-text="selected.grid_row ? selected.grid_row + '. satır, ' + selected.grid_col + '. sütun' : 'Belirlenmemiş'"></dd>
                            </div>
                            <template x-if="selected.vehicle">
                                <div class="flex justify-between gap-4">
                                    <dt class="text-slate-500 dark:text-slate-400">Araç</dt>
                                    <dd><span class="plate" x-text="selected.vehicle.plate_formatted"></span></dd>
                                </div>
                            </template>
                            <template x-if="selected.vehicle">
                                <div class="flex justify-between gap-4">
                                    <dt class="text-slate-500 dark:text-slate-400">Giriş</dt>
                                    <dd class="font-medium" x-text="entry(selected.vehicle.entry_at)"></dd>
                                </div>
                            </template>
                        </dl>

                        <p x-show="selected.display_status === 'reserved' && selected.status === 'available'" class="mt-3 rounded-lg bg-amber-50 p-3 text-xs text-amber-900 dark:bg-amber-500/10 dark:text-amber-200">Önümüzdeki 60 dakika içinde rezervasyonu var veya bir aboneye ayrılmış.</p>
                        <p x-show="selected.status === 'occupied'" class="mt-3 rounded-lg bg-slate-100 p-3 text-xs text-slate-600 dark:bg-slate-800 dark:text-slate-300">Araç içeride olduğu için durumu elle değiştirilemez; çıkış yapılınca otomatik boşalır.</p>

                        <p x-show="panelError" x-cloak class="field-error" x-text="panelError"></p>

                        <div x-show="canEdit" x-cloak class="mt-5 space-y-2">
                            <button type="button" class="btn btn-secondary w-full" @click="openEdit()">Kod ve konumu düzenle</button>
                            <button type="button" x-show="selected.status === 'available'" class="btn btn-secondary w-full" :disabled="busyPanel" @click="setStatus('out_of_service')">Hizmet dışı bırak</button>
                            <button type="button" x-show="selected.status === 'out_of_service'" class="btn btn-primary w-full" :disabled="busyPanel" @click="setStatus('available')">Hizmete al</button>
                            <button type="button" x-show="canRemove(selected)" class="btn btn-outline-danger w-full" @click="removeError = ''; removeOpen = true">Park yerini sil</button>
                            <p x-show="isFree(selected) && selected.has_history" class="text-xs text-slate-500 dark:text-slate-400">Bu yerin geçmiş park, rezervasyon veya abonelik kaydı var; silinemez. Kullanmayacaksanız hizmet dışı bırakın.</p>
                        </div>
                    </div>
                </template>
            </aside>
        </div>

        {{-- ========================== AYARLAR =========================== --}}
        <div x-show="tab === 'settings' && canManage" x-cloak class="mt-5 grid gap-4 lg:grid-cols-2">
            <section class="card p-5">
                <h3 class="font-semibold">Genel bilgiler</h3>
                <form @submit.prevent="saveGeneral()" class="mt-4 space-y-4">
                    <div x-show="fail.general" x-cloak class="alert-error" role="alert" x-text="fail.general"></div>

                    <div>
                        <label for="g-name" class="label">Otopark adı</label>
                        <input id="g-name" type="text" x-model="general.name" required maxlength="150" class="input" :class="fe('general', 'name') && 'input-error'">
                        <p class="field-error" x-show="fe('general', 'name')" x-text="fe('general', 'name')"></p>
                    </div>

                    <div>
                        <label for="g-address" class="label">Adres</label>
                        <input id="g-address" type="text" x-model="general.address" maxlength="500" class="input" :class="fe('general', 'address') && 'input-error'">
                        <p class="field-error" x-show="fe('general', 'address')" x-text="fe('general', 'address')"></p>
                    </div>

                    <div>
                        <label for="g-status" class="label">Durum</label>
                        <select id="g-status" x-model="general.status" class="input">
                            <option value="active">Aktif</option>
                            <option value="inactive">Pasif (rezervasyon ve giriş kapalı)</option>
                        </select>
                    </div>

                    <div class="flex items-center justify-end gap-3">
                        <span x-show="ok.general" x-cloak class="text-sm text-emerald-600 dark:text-emerald-400" x-text="ok.general"></span>
                        <button type="submit" class="btn btn-primary" :disabled="busy.general">Kaydet</button>
                    </div>
                </form>
            </section>

            <section class="card p-5">
                <h3 class="font-semibold">Rezervasyon kuralları</h3>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Yeni rezervasyonlara uygulanır; mevcut rezervasyonlar etkilenmez.</p>

                <form @submit.prevent="saveRules()" class="mt-4 space-y-4">
                    <div x-show="fail.rules" x-cloak class="alert-error" role="alert" x-text="fail.rules"></div>

                    <div>
                        <label for="r-mode" class="label">Süre modeli</label>
                        <select id="r-mode" x-model="rules.mode" class="input">
                            <option value="flexible">Esnek başlangıç ve bitiş saati</option>
                            <option value="fixed">Sabit süre seçenekleri</option>
                        </select>
                    </div>

                    <div class="grid grid-cols-2 gap-4" x-show="rules.mode === 'flexible'">
                        <div>
                            <label for="r-min" class="label">En az süre (dk)</label>
                            <input id="r-min" type="number" min="15" x-model="rules.min" class="input" :class="fe('rules', 'min_duration_minutes') && 'input-error'">
                            <p class="field-error" x-show="fe('rules', 'min_duration_minutes')" x-text="fe('rules', 'min_duration_minutes')"></p>
                        </div>
                        <div>
                            <label for="r-max" class="label">En fazla süre (dk)</label>
                            <input id="r-max" type="number" min="15" x-model="rules.max" class="input" :class="fe('rules', 'max_duration_minutes') && 'input-error'">
                            <p class="field-error" x-show="fe('rules', 'max_duration_minutes')" x-text="fe('rules', 'max_duration_minutes')"></p>
                        </div>
                    </div>

                    <div x-show="rules.mode === 'fixed'" x-cloak>
                        <label for="r-fixed" class="label">Süre seçenekleri (dakika, virgülle)</label>
                        <input id="r-fixed" type="text" x-model="rules.fixed" placeholder="60, 120, 240, 480" class="input" :class="feAny('rules', 'fixed_durations') && 'input-error'">
                        <p class="field-error" x-show="feAny('rules', 'fixed_durations')" x-text="feAny('rules', 'fixed_durations')"></p>
                    </div>

                    <div class="grid grid-cols-3 gap-4">
                        <div>
                            <label for="r-grace" class="label">Tolerans (dk)</label>
                            <input id="r-grace" type="number" min="0" x-model="rules.grace" class="input" :class="fe('rules', 'grace_minutes') && 'input-error'">
                            <p class="field-error" x-show="fe('rules', 'grace_minutes')" x-text="fe('rules', 'grace_minutes')"></p>
                        </div>
                        <div>
                            <label for="r-cutoff" class="label">İptal sınırı (dk)</label>
                            <input id="r-cutoff" type="number" min="0" x-model="rules.cutoff" class="input" :class="fe('rules', 'cancellation_cutoff_minutes') && 'input-error'">
                            <p class="field-error" x-show="fe('rules', 'cancellation_cutoff_minutes')" x-text="fe('rules', 'cancellation_cutoff_minutes')"></p>
                        </div>
                        <div>
                            <label for="r-advance" class="label">En erken (gün)</label>
                            <input id="r-advance" type="number" min="1" x-model="rules.advance" class="input" :class="fe('rules', 'max_advance_days') && 'input-error'">
                            <p class="field-error" x-show="fe('rules', 'max_advance_days')" x-text="fe('rules', 'max_advance_days')"></p>
                        </div>
                    </div>

                    <p class="text-xs text-slate-500 dark:text-slate-400">Tolerans: rezervasyon saatinden sonra aracın girmesi için tanınan süre; dolunca rezervasyon “gelmedi” olur. İptal sınırı: başlangıçtan kaç dakika öncesine kadar müşteri iptal edebilir. En erken: rezervasyon en fazla kaç gün sonrasına yapılabilir.</p>

                    <div class="flex items-center justify-end gap-3">
                        <span x-show="ok.rules" x-cloak class="text-sm text-emerald-600 dark:text-emerald-400" x-text="ok.rules"></span>
                        <button type="submit" class="btn btn-primary" :disabled="busy.rules">Kaydet</button>
                    </div>
                </form>
            </section>

            <section class="card p-5">
                <h3 class="font-semibold">Rezervasyonsuz araç kabulü</h3>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Kapalıyken yalnızca rezervasyonlu ve aboneli araçlar girebilir. İçerideki araçların çıkışı etkilenmez.</p>

                <form @submit.prevent="saveWalkIn()" class="mt-4 space-y-4">
                    <div x-show="fail.walkIn" x-cloak class="alert-error" role="alert" x-text="fail.walkIn"></div>

                    <label class="flex items-center gap-3 text-sm">
                        <input type="checkbox" x-model="walkIn" class="h-4 w-4 rounded border-slate-300">
                        <span>Rezervasyonsuz araç kabul edilsin</span>
                    </label>

                    <div class="flex items-center justify-end gap-3">
                        <span x-show="ok.walkIn" x-cloak class="text-sm text-emerald-600 dark:text-emerald-400" x-text="ok.walkIn"></span>
                        <button type="submit" class="btn btn-primary" :disabled="busy.walkIn">Kaydet</button>
                    </div>
                </form>
            </section>

            <section class="card p-5">
                <h3 class="font-semibold">Abonelik modeli</h3>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Bitmemiş abonelikler varken model değiştirilemez.</p>

                <form @submit.prevent="saveSubscription()" class="mt-4 space-y-4">
                    <div x-show="fail.subscription" x-cloak class="alert-error" role="alert" x-text="fail.subscription"></div>

                    <div>
                        <label for="s-model" class="label">Model</label>
                        <select id="s-model" x-model="subModel" class="input">
                            <option value="">Abonelik satılmıyor</option>
                            <option value="general">Genel kullanım</option>
                            <option value="fixed_spot">Sabit yer</option>
                        </select>
                    </div>

                    <div class="flex items-center justify-end gap-3">
                        <span x-show="ok.subscription" x-cloak class="text-sm text-emerald-600 dark:text-emerald-400" x-text="ok.subscription"></span>
                        <button type="submit" class="btn btn-primary" :disabled="busy.subscription">Kaydet</button>
                    </div>
                </form>
            </section>
        </div>

        {{-- ============================ MODALLAR ============================ --}}

        {{-- Park yeri ekle --}}
        <div x-show="addOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4" @keydown.escape.window="addOpen = false">
            <div class="absolute inset-0 bg-slate-900/60" @click="addOpen = false"></div>
            <div class="card relative w-full max-w-md p-6" role="dialog" aria-modal="true">
                <h2 class="text-lg font-semibold">Park yeri ekle</h2>

                <form @submit.prevent="saveAdd()" class="mt-4 space-y-4">
                    <div x-show="addFail" x-cloak class="alert-error" role="alert" x-text="addFail"></div>

                    <div>
                        <label for="add-code" class="label">Kod</label>
                        <input id="add-code" type="text" x-ref="addCode" x-model="add.code" maxlength="16" required placeholder="A01" class="input uppercase" :class="(addErrors.code || [])[0] && 'input-error'">
                        <p class="field-error" x-show="(addErrors.code || [])[0]" x-text="(addErrors.code || [])[0]"></p>
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label for="add-row" class="label">Satır <span class="font-normal text-slate-500 dark:text-slate-400">(ops.)</span></label>
                            <input id="add-row" type="number" min="1" x-model="add.grid_row" class="input" :class="(addErrors.grid_row || [])[0] && 'input-error'">
                            <p class="field-error" x-show="(addErrors.grid_row || [])[0]" x-text="(addErrors.grid_row || [])[0]"></p>
                        </div>
                        <div>
                            <label for="add-col" class="label">Sütun <span class="font-normal text-slate-500 dark:text-slate-400">(ops.)</span></label>
                            <input id="add-col" type="number" min="1" x-model="add.grid_col" class="input" :class="(addErrors.grid_col || [])[0] && 'input-error'">
                            <p class="field-error" x-show="(addErrors.grid_col || [])[0]" x-text="(addErrors.grid_col || [])[0]"></p>
                        </div>
                    </div>

                    <div class="flex justify-end gap-2">
                        <button type="button" class="btn btn-secondary" @click="addOpen = false">Vazgeç</button>
                        <button type="submit" class="btn btn-primary" :disabled="addBusy" x-text="addBusy ? 'Ekleniyor…' : 'Ekle'"></button>
                    </div>
                </form>
            </div>
        </div>

        @include('parking-lots.partials.spot-import')

        {{-- Toplu ekle --}}
        <div x-show="bulkOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4" @keydown.escape.window="bulkOpen = false">
            <div class="absolute inset-0 bg-slate-900/60" @click="bulkOpen = false"></div>
            <div class="card relative w-full max-w-md p-6" role="dialog" aria-modal="true">
                <h2 class="text-lg font-semibold">Toplu park yeri ekle</h2>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Örnek: önek <b>B</b>, 1–20 → B01 … B20. Satır verirseniz planda yan yana dizilir.</p>

                <form @submit.prevent="saveBulk()" class="mt-4 space-y-4">
                    <div x-show="bulkFail" x-cloak class="alert-error" role="alert" x-text="bulkFail"></div>

                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label for="bulk-prefix" class="label">Önek (harf)</label>
                            <input id="bulk-prefix" type="text" x-ref="bulkPrefix" x-model="bulk.prefix" maxlength="3" required placeholder="B" class="input uppercase" :class="(bulkErrors.prefix || [])[0] && 'input-error'">
                            <p class="field-error" x-show="(bulkErrors.prefix || [])[0]" x-text="(bulkErrors.prefix || [])[0]"></p>
                        </div>
                        <div>
                            <label for="bulk-row" class="label">Satır <span class="font-normal text-slate-500 dark:text-slate-400">(ops.)</span></label>
                            <input id="bulk-row" type="number" min="1" x-model="bulk.grid_row" class="input" :class="(bulkErrors.grid_row || [])[0] && 'input-error'">
                            <p class="field-error" x-show="(bulkErrors.grid_row || [])[0]" x-text="(bulkErrors.grid_row || [])[0]"></p>
                        </div>
                    </div>

                    <div class="grid grid-cols-3 gap-4">
                        <div>
                            <label for="bulk-from" class="label">Başlangıç no</label>
                            <input id="bulk-from" type="number" min="1" x-model="bulk.from" required class="input" :class="(bulkErrors.from || [])[0] && 'input-error'">
                            <p class="field-error" x-show="(bulkErrors.from || [])[0]" x-text="(bulkErrors.from || [])[0]"></p>
                        </div>
                        <div>
                            <label for="bulk-to" class="label">Bitiş no</label>
                            <input id="bulk-to" type="number" min="1" x-model="bulk.to" required class="input" :class="(bulkErrors.to || [])[0] && 'input-error'">
                            <p class="field-error" x-show="(bulkErrors.to || [])[0]" x-text="(bulkErrors.to || [])[0]"></p>
                        </div>
                        <div>
                            <label for="bulk-pad" class="label">Hane</label>
                            <input id="bulk-pad" type="number" min="1" max="4" x-model="bulk.pad" class="input">
                        </div>
                    </div>

                    <div class="flex justify-end gap-2">
                        <button type="button" class="btn btn-secondary" @click="bulkOpen = false">Vazgeç</button>
                        <button type="submit" class="btn btn-primary" :disabled="bulkBusy" x-text="bulkBusy ? 'Ekleniyor…' : 'Ekle'"></button>
                    </div>
                </form>
            </div>
        </div>

        {{-- Düzenle --}}
        <div x-show="editOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4" @keydown.escape.window="editOpen = false">
            <div class="absolute inset-0 bg-slate-900/60" @click="editOpen = false"></div>
            <div class="card relative w-full max-w-md p-6" role="dialog" aria-modal="true">
                <h2 class="text-lg font-semibold">Park yerini düzenle</h2>

                <form @submit.prevent="saveEdit()" class="mt-4 space-y-4">
                    <div x-show="editFail" x-cloak class="alert-error" role="alert" x-text="editFail"></div>

                    <div>
                        <label for="edit-code" class="label">Kod</label>
                        <input id="edit-code" type="text" x-model="edit.code" maxlength="16" required class="input uppercase" :class="(editErrors.code || [])[0] && 'input-error'">
                        <p class="field-error" x-show="(editErrors.code || [])[0]" x-text="(editErrors.code || [])[0]"></p>
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label for="edit-row" class="label">Satır</label>
                            <input id="edit-row" type="number" min="1" x-model="edit.grid_row" class="input" :class="(editErrors.grid_row || [])[0] && 'input-error'">
                            <p class="field-error" x-show="(editErrors.grid_row || [])[0]" x-text="(editErrors.grid_row || [])[0]"></p>
                        </div>
                        <div>
                            <label for="edit-col" class="label">Sütun</label>
                            <input id="edit-col" type="number" min="1" x-model="edit.grid_col" class="input" :class="(editErrors.grid_col || [])[0] && 'input-error'">
                            <p class="field-error" x-show="(editErrors.grid_col || [])[0]" x-text="(editErrors.grid_col || [])[0]"></p>
                        </div>
                    </div>

                    <p class="text-xs text-slate-500 dark:text-slate-400">Satır ve sütunu boş bırakırsanız park yeri planda konumsuz kalır.</p>

                    <div class="flex justify-end gap-2">
                        <button type="button" class="btn btn-secondary" @click="editOpen = false">Vazgeç</button>
                        <button type="submit" class="btn btn-primary" :disabled="editBusy" x-text="editBusy ? 'Kaydediliyor…' : 'Kaydet'"></button>
                    </div>
                </form>
            </div>
        </div>

        {{-- Silme onayı --}}
        <div x-show="removeOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4" @keydown.escape.window="removeOpen = false">
            <div class="absolute inset-0 bg-slate-900/60" @click="removeOpen = false"></div>
            <div class="card relative w-full max-w-md p-6" role="dialog" aria-modal="true">
                <h2 class="text-lg font-semibold">Park yerini sil</h2>
                <p class="mt-2 text-sm text-slate-600 dark:text-slate-300"><b x-text="selected ? selected.code : ''"></b> kalıcı olarak silinecek. Geçmişi (işlem veya rezervasyonu) olan park yerleri silinemez; onları “hizmet dışı” bırakın.</p>
                <p class="field-error" x-show="removeError" x-text="removeError"></p>

                <div class="mt-6 flex justify-end gap-2">
                    <button type="button" class="btn btn-secondary" @click="removeOpen = false">Vazgeç</button>
                    <button type="button" class="btn btn-danger" :disabled="removeBusy" @click="remove()" x-text="removeBusy ? 'Siliniyor…' : 'Sil'"></button>
                </div>
            </div>
        </div>

        {{-- Rezervasyon çakışması uyarısı --}}
        <div x-show="conflict" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4" @keydown.escape.window="conflict = null">
            <div class="absolute inset-0 bg-slate-900/60" @click="conflict = null"></div>
            <div class="card relative w-full max-w-lg p-6" role="dialog" aria-modal="true">
                <template x-if="conflict">
                    <div>
                        <h2 class="text-lg font-semibold">Bu park yerinin rezervasyonları var</h2>
                        <p class="mt-2 text-sm text-slate-600 dark:text-slate-300">
                            <b x-text="conflict.spot.code"></b> hizmet dışı bırakılırsa aşağıdaki <span x-text="conflict.count"></span> rezervasyon <b>otomatik iptal edilmez</b>; ayrıca ilgilenmeniz gerekir.
                        </p>

                        <ul class="mt-4 max-h-60 divide-y divide-slate-100 overflow-y-auto rounded-lg border border-slate-200 text-sm dark:divide-slate-800 dark:border-slate-800">
                            <template x-for="r in conflict.items" :key="r.id">
                                <li class="flex items-center justify-between gap-3 px-3 py-2">
                                    <span class="font-medium" x-text="(r.customer && r.customer.name) || 'Müşteri'"></span>
                                    <span class="text-xs text-slate-500 dark:text-slate-400" x-text="entry(r.starts_at) + ' → ' + clock(r.ends_at)"></span>
                                </li>
                            </template>
                        </ul>

                        <div class="mt-6 flex justify-end gap-2">
                            <button type="button" class="btn btn-secondary" @click="conflict = null">Vazgeç</button>
                            <button type="button" class="btn btn-danger" :disabled="busyPanel" @click="setStatus('out_of_service', true)">Yine de hizmet dışı bırak</button>
                        </div>
                    </div>
                </template>
            </div>
        </div>
    </div>
@endsection
