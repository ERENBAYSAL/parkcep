@extends('layouts.app')

@section('title', 'Teslim yetkililerim')
@section('heading', 'Teslim yetkililerim')

@section('content')
    <div x-data="customerPickups()" class="mx-auto max-w-5xl">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <p class="max-w-2xl text-sm text-slate-500 dark:text-slate-400">Aracınızı sizin yerinize teslim alabilecek kişiler. Rezervasyonla veya abonelikle giren aracınızda görevli çıkışta bu listeyi görür ve teslim alanın kimliğini kontrol eder. Listede olmayan biri araç almaya gelirse görevli durumu ayrıca kayda geçirir.</p>
            <button type="button" class="btn btn-primary" @click="openForm()"><x-icon name="plus" size="h-4 w-4" /> Yetkili ekle</button>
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
                            <th scope="col" class="px-5 py-3 font-medium">Kişi</th>
                            <th scope="col" class="px-5 py-3 font-medium">Telefon</th>
                            <th scope="col" class="px-5 py-3 font-medium">Yakınlık</th>
                            <th scope="col" class="px-5 py-3 font-medium">Araç</th>
                            <th scope="col" class="px-5 py-3 font-medium">Geçerlilik</th>
                            <th scope="col" class="cell-actions px-5 py-3 text-right font-medium">İşlem</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        <template x-for="p in rows" :key="p.id">
                            <tr>
                                <td class="px-5 py-3 font-medium" x-text="p.name"></td>
                                <td class="whitespace-nowrap px-5 py-3 text-slate-500 dark:text-slate-400" x-text="p.phone || '—'"></td>
                                <td class="px-5 py-3 text-slate-500 dark:text-slate-400" x-text="p.relation || '—'"></td>
                                <td class="whitespace-nowrap px-5 py-3"><span x-show="p.vehicle" class="plate" x-text="p.vehicle ? plate(p.vehicle.plate) : ''"></span><span x-show="!p.vehicle">Tüm araçlarım</span></td>
                                <td class="whitespace-nowrap px-5 py-3 text-slate-500 dark:text-slate-400" x-text="p.valid_until ? when(p.valid_until) + ' tarihine kadar' : 'Süresiz'"></td>
                                <td class="cell-actions whitespace-nowrap px-5 py-3 text-right"><button type="button" class="text-sm font-semibold text-rose-600 hover:underline dark:text-rose-400" @click="askRemove(p)">Kaldır</button></td>
                            </tr>
                        </template>
                        <template x-if="!loading && !error && rows.length === 0">
                            <tr><td colspan="6"><x-empty-state text="Henüz teslim yetkilisi tanımlamadınız." /></td></tr>
                        </template>
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Ekle --}}
        <x-modal show="formOpen" title="Teslim yetkilisi ekle" close="formOpen = false">
            <form @submit.prevent="save()" class="mt-4 space-y-4">
                <div x-show="formError" x-cloak class="alert-error" role="alert" x-text="formError"></div>

                <div>
                    <label for="p-name" class="label">Ad soyad</label>
                    <input id="p-name" type="text" x-model="form.name" maxlength="120" class="input" :class="err('name') && 'input-error'">
                    <p class="field-error" x-show="err('name')" x-text="err('name')"></p>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label for="p-phone" class="label">Telefon <span class="font-normal text-slate-500 dark:text-slate-400">(ops.)</span></label>
                        <input id="p-phone" type="tel" x-phone x-model="form.phone" maxlength="20" class="input" :class="err('phone') && 'input-error'">
                        <p class="field-error" x-show="err('phone')" x-text="err('phone')"></p>
                    </div>
                    <div>
                        <label for="p-relation" class="label">Yakınlık <span class="font-normal text-slate-500 dark:text-slate-400">(ops.)</span></label>
                        <input id="p-relation" type="text" x-model="form.relation" maxlength="60" placeholder="Eşim, şoförüm…" class="input">
                    </div>
                </div>

                <div>
                    <label for="p-vehicle" class="label">Hangi araç için?</label>
                    <select id="p-vehicle" x-model="form.vehicle_id" class="input" :class="err('vehicle_id') && 'input-error'">
                        <option value="">Tüm araçlarım</option>
                        <template x-for="v in vehicles" :key="v.id">
                            <option :value="v.id" x-text="plate(v.plate)"></option>
                        </template>
                    </select>
                    <p class="field-error" x-show="err('vehicle_id')" x-text="err('vehicle_id')"></p>
                </div>

                <div>
                    <label for="p-until" class="label">Geçerlilik bitişi <span class="font-normal text-slate-500 dark:text-slate-400">(boşsa süresiz)</span></label>
                    <input id="p-until" type="datetime-local" x-model="form.valid_until" class="input" :class="err('valid_until') && 'input-error'">
                    <p class="field-error" x-show="err('valid_until')" x-text="err('valid_until')"></p>
                </div>

                <div class="flex justify-end gap-2">
                    <button type="button" class="btn btn-secondary" @click="formOpen = false">Vazgeç</button>
                    <button type="submit" class="btn btn-primary" :disabled="busy" x-text="busy ? 'Kaydediliyor…' : 'Ekle'"></button>
                </div>
            </form>
        </x-modal>

        {{-- Kaldır --}}
        <x-modal show="removeTarget" title="Yetkiliyi kaldır" close="removeTarget = null">
            <template x-if="removeTarget">
                <div class="mt-4 space-y-4">
                    <p class="text-sm text-slate-600 dark:text-slate-300"><b x-text="removeTarget.name"></b> artık aracınızı teslim alma yetkilisi olmayacak.</p>
                    <p class="field-error" x-show="removeError" x-text="removeError"></p>
                    <div class="flex justify-end gap-2">
                        <button type="button" class="btn btn-secondary" @click="removeTarget = null">Vazgeç</button>
                        <button type="button" class="btn btn-danger" :disabled="removeBusy" @click="remove()" x-text="removeBusy ? 'Kaldırılıyor…' : 'Kaldır'"></button>
                    </div>
                </div>
            </template>
        </x-modal>
    </div>
@endsection
