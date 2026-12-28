@extends('layouts.app')

@section('title', 'Araçlarım')
@section('heading', 'Araçlarım')

@section('content')
    <div x-data="customerVehicles()" class="mx-auto max-w-5xl">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="max-w-2xl text-sm text-slate-500 dark:text-slate-400">Rezervasyon ve aboneliklerde kullanacağınız araçlar. Plaka sonradan değiştirilemez; marka, model ve renk değiştirilebilir.</p>
            <button type="button" class="btn btn-primary" @click="openForm()"><x-icon name="plus" size="h-4 w-4" /> Araç ekle</button>
        </div>

        <div x-show="notice" x-cloak class="alert-success mt-4 flex items-center justify-between gap-3">
            <span x-text="notice"></span>
            <button type="button" class="link text-sm" @click="notice = ''">Kapat</button>
        </div>
        <div x-show="error" x-cloak class="alert-error mt-4" role="alert" x-text="error"></div>

        <div class="mt-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <template x-for="v in vehicles" :key="v.id">
                <section class="card flex flex-col p-5">
                    <div class="flex items-start justify-between gap-3">
                        <span class="stat-icon stat-blue"><x-icon name="car" /></span>
                        <div class="flex gap-3 text-sm">
                            <button type="button" class="link" @click="openForm(v)">Düzenle</button>
                            <button type="button" class="font-semibold text-rose-600 hover:underline dark:text-rose-400" @click="askRemove(v)">Sil</button>
                        </div>
                    </div>
                    <p class="mt-4"><span class="plate plate-lg" x-text="plate(v.plate)"></span></p>
                    <p class="mt-1 text-sm text-slate-500 dark:text-slate-400" x-text="line(v) || 'Marka / model / renk girilmemiş'"></p>
                </section>
            </template>
        </div>

        <div x-show="!loading && !error && vehicles.length === 0" x-cloak class="card mt-5">
            <x-empty-state text="Henüz araç eklemediniz." />
        </div>

        {{-- Ekle / düzenle --}}
        <x-modal show="formOpen" title="Araç bilgileri" close="formOpen = false">
            <form @submit.prevent="save()" class="mt-4 space-y-4">
                <div x-show="formError" x-cloak class="alert-error" role="alert" x-text="formError"></div>

                <div>
                    <label for="v-plate" class="label">Plaka</label>
                    <input id="v-plate" type="text" x-plate x-model="form.plate" :disabled="form.id !== null" maxlength="12" autocomplete="off" placeholder="34 ABC 123" class="input font-mono uppercase" :class="err('plate') && 'input-error'">
                    <p class="field-error" x-show="err('plate')" x-text="err('plate')"></p>
                </div>

                <div class="grid gap-3 sm:grid-cols-3">
                    <div>
                        <label for="v-brand" class="label">Marka</label>
                        <select id="v-brand" class="input" :disabled="false" :class="err('brand') && 'input-error'" @change="form.brand = $event.target.value; form.model = ''; form.color = ''">
                            <option value="" x-text="'Marka seçin'"></option>
                            <template x-for="o in brandOptions(form.brand)" :key="o"><option :value="o" :selected="o === form.brand" x-text="o"></option></template>
                        </select>
                        <p class="field-error" x-show="err('brand')" x-text="err('brand')"></p>
                    </div>
                    <div>
                        <label for="v-model" class="label">Model</label>
                        <select id="v-model" class="input" :disabled="!form.brand" :class="err('model') && 'input-error'" @change="form.model = $event.target.value; form.color = ''">
                            <option value="" x-text="form.brand ? 'Model seçin' : 'Önce marka seçin'"></option>
                            <template x-for="o in modelOptions(form.brand, form.model)" :key="o"><option :value="o" :selected="o === form.model" x-text="o"></option></template>
                        </select>
                        <p class="field-error" x-show="err('model')" x-text="err('model')"></p>
                    </div>
                    <div>
                        <label for="v-color" class="label">Renk</label>
                        <select id="v-color" class="input" :disabled="!form.model" :class="err('color') && 'input-error'" @change="form.color = $event.target.value;">
                            <option value="" x-text="form.model ? 'Renk seçin' : 'Önce model seçin'"></option>
                            <template x-for="o in colorOptions(form.brand, form.model, form.color)" :key="o"><option :value="o" :selected="o === form.color" x-text="o"></option></template>
                        </select>
                        <p class="field-error" x-show="err('color')" x-text="err('color')"></p>
                    </div>
                </div>

                <div class="flex justify-end gap-2">
                    <button type="button" class="btn btn-secondary" @click="formOpen = false">Vazgeç</button>
                    <button type="submit" class="btn btn-primary" :disabled="busy" x-text="busy ? 'Kaydediliyor…' : 'Kaydet'"></button>
                </div>
            </form>
        </x-modal>

        {{-- Silme onayı --}}
        <x-modal show="removeTarget" title="Aracı sil" close="removeTarget = null">
            <template x-if="removeTarget">
                <div class="mt-4 space-y-4">
                    <p class="text-sm text-slate-600 dark:text-slate-300"><span class="plate" x-text="plate(removeTarget.plate)"></span> aracı hesabınızdan silinecek. Aktif veya gelecekteki rezervasyonu ya da aboneliği olan araç silinemez.</p>
                    <p class="field-error" x-show="removeError" x-text="removeError"></p>
                    <div class="flex justify-end gap-2">
                        <button type="button" class="btn btn-secondary" @click="removeTarget = null">Vazgeç</button>
                        <button type="button" class="btn btn-danger" :disabled="removeBusy" @click="remove()" x-text="removeBusy ? 'Siliniyor…' : 'Aracı sil'"></button>
                    </div>
                </div>
            </template>
        </x-modal>
    </div>
@endsection
