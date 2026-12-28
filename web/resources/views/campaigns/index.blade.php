@extends('layouts.app')

@section('title', 'Kampanyalar')
@section('heading', 'Kampanyalar')

@section('content')
    <div x-data="campaignsPage()" class="mx-auto max-w-6xl">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="max-w-2xl text-sm text-slate-500 dark:text-slate-400">İndirim, kampanya sürerken giren araçların çıkış ücretine kendiliğinden uygulanır. Birden fazla kampanya uyarsa müşteri için en avantajlı olanı seçilir.</p>
            <button type="button" class="btn btn-primary" @click="openCreate()"><x-icon name="plus" size="h-4 w-4" /> Yeni kampanya</button>
        </div>

        <div x-show="notice" x-cloak class="alert-success mt-4 flex items-center justify-between gap-3"><span x-text="notice"></span><button type="button" class="link text-sm" @click="notice = ''">Kapat</button></div>
        <div x-show="error" x-cloak class="alert-error mt-4" role="alert" x-text="error"></div>
        <div x-show="loading" class="mt-5 grid gap-4 lg:grid-cols-2"><div class="card h-44 animate-pulse"></div><div class="card h-44 animate-pulse"></div></div>

        <div x-show="!loading && !error && items.length === 0" x-cloak class="card mt-5 px-5 pb-8">
            <x-empty-state text="Henüz kampanya yok. Hazır bir örnekle başlayabilirsiniz." />
            <div class="flex flex-wrap justify-center gap-2">
                <template x-for="p in presets" :key="p.label"><button type="button" class="chip" @click="openCreate(p)" x-text="p.label"></button></template>
            </div>
        </div>

        <div class="mt-5 grid gap-4 lg:grid-cols-2">
            <template x-for="c in items" :key="c.id">
                <article class="coupon" :class="(c.state === 'ended' || c.state === 'paused') && 'is-off'">
                    <div class="coupon-stub"><b x-text="big(c.discount_type, c.discount_value)"></b><span>indirim</span></div>
                    <div class="coupon-body">
                        <div class="flex items-start justify-between gap-3">
                            <h2 class="min-w-0 text-xl font-semibold" x-text="c.name"></h2>
                            <span class="badge shrink-0" :class="stateOf(c).cls" x-text="stateOf(c).label"></span>
                        </div>
                        <p class="mt-1 text-sm font-medium" x-text="range(c.starts_on, c.ends_on)"></p>
                        <ul class="mt-2 text-sm text-slate-600 dark:text-slate-300">
                            <template x-for="r in rules(c)" :key="r"><li x-text="r"></li></template>
                        </ul>
                        <p class="mt-3 text-sm text-slate-500 dark:text-slate-400" x-text="c.used_count ? c.used_count + ' araç yararlandı, toplam ' + c.discount_total_formatted + ' indirim' : 'Henüz kullanılmadı'"></p>

                        <div class="mt-3 flex flex-wrap gap-4 text-sm">
                            <button type="button" class="link" @click="openEdit(c)">Düzenle</button>
                            <button type="button" class="link" x-show="c.state === 'active' || c.state === 'planned'" :disabled="busy" @click="setPaused(c, true)">Durdur</button>
                            <button type="button" class="link" x-show="c.state === 'paused'" :disabled="busy" @click="setPaused(c, false)">Yeniden başlat</button>
                            <button type="button" class="font-semibold text-red-700 dark:text-red-300" x-show="c.used_count === 0" @click="removeTarget = c; actionError = ''">Sil</button>
                        </div>
                    </div>
                </article>
            </template>
        </div>

        {{-- Oluşturma / düzenleme --}}
        <x-modal show="formOpen" title="Kampanya" max="max-w-2xl" close="formOpen = false">
            <form @submit.prevent="save()" class="mt-4 space-y-5" novalidate>
                <div class="coupon">
                    <div class="coupon-stub"><b x-text="big(form.type, formValue())"></b><span>indirim</span></div>
                    <div class="coupon-body">
                        <p class="font-display text-xl font-semibold" x-text="form.name || 'Kampanya adı'"></p>
                        <p class="mt-1 text-sm font-medium" x-text="range(form.starts_on, form.ends_on)"></p>
                        <p class="mt-2 text-sm text-slate-600 dark:text-slate-300" x-text="example() || 'İndirimi girince örnek hesap burada görünür.'"></p>
                    </div>
                </div>

                <div x-show="!form.id" class="flex flex-wrap items-center gap-2 text-sm">
                    <span class="text-slate-500 dark:text-slate-400">Hazır örnek:</span>
                    <template x-for="p in presets" :key="p.label"><button type="button" class="chip" @click="openCreate(p)" x-text="p.label"></button></template>
                </div>

                <div x-show="formError" x-cloak class="alert-error" role="alert" x-text="formError"></div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label for="c-name" class="label">Kampanya adı</label>
                        <input id="c-name" type="text" x-model="form.name" maxlength="80" class="input" :class="err('name') && 'input-error'" placeholder="Örn. Yılbaşı indirimi">
                        <p class="field-error" x-show="err('name')" x-text="err('name')"></p>
                    </div>
                    <div>
                        <label for="c-type" class="label">İndirim türü</label>
                        <select id="c-type" x-model="form.type" class="input"><option value="percent">Yüzde (%)</option><option value="amount">Sabit tutar (TL)</option></select>
                    </div>
                    <div>
                        <label for="c-value" class="label" x-text="form.type === 'percent' ? 'Yüzde kaç?' : 'Kaç TL?'"></label>
                        <input id="c-value" type="text" inputmode="decimal" x-model="form.value" maxlength="10" class="input" :class="err('discount_value') && 'input-error'" :placeholder="form.type === 'percent' ? '20' : '50'">
                        <p class="field-error" x-show="err('discount_value')" x-text="err('discount_value')"></p>
                    </div>
                    <div>
                        <label for="c-from" class="label">Başlangıç</label>
                        <input id="c-from" type="date" x-model="form.starts_on" class="input" :class="err('starts_on') && 'input-error'">
                        <p class="field-error" x-show="err('starts_on')" x-text="err('starts_on')"></p>
                    </div>
                    <div>
                        <label for="c-to" class="label">Bitiş (bu gün dahil)</label>
                        <input id="c-to" type="date" x-model="form.ends_on" class="input" :class="err('ends_on') && 'input-error'">
                        <p class="field-error" x-show="err('ends_on')" x-text="err('ends_on')"></p>
                    </div>
                    <div>
                        <label for="c-aud" class="label">Kimler yararlanır?</label>
                        <select id="c-aud" x-model="form.audience" class="input"><template x-for="a in audiences" :key="a.key"><option :value="a.key" :selected="a.key === form.audience" x-text="a.label"></option></template></select>
                    </div>
                    <div>
                        <label for="c-min" class="label">En az kalma süresi</label>
                        <select id="c-min" x-model.number="form.min_minutes" class="input"><template x-for="m in stays" :key="m"><option :value="m" :selected="m === form.min_minutes" x-text="stayLabel(m)"></option></template></select>
                    </div>
                </div>

                <div>
                    <p id="c-days" class="label">Günler <span class="font-normal text-slate-500 dark:text-slate-400" x-text="'· ' + dayText(form.weekdays)"></span></p>
                    <div class="flex flex-wrap gap-2" role="group" aria-labelledby="c-days">
                        <template x-for="(d, i) in days" :key="d"><button type="button" class="chip" :class="form.weekdays.includes(i + 1) && 'is-on'" :aria-pressed="form.weekdays.includes(i + 1)" @click="toggleDay(i + 1)" x-text="d"></button></template>
                    </div>
                </div>

                <fieldset x-show="lots.length > 1">
                    <legend class="label">Otoparklar <span class="font-normal text-slate-500 dark:text-slate-400" x-text="form.lots.length ? '' : '· seçmezseniz hepsinde geçerli'"></span></legend>
                    <div class="flex flex-wrap gap-x-5 gap-y-2 text-sm">
                        <template x-for="l in lots" :key="l.id"><label class="flex items-center gap-2"><input type="checkbox" :value="l.id" x-model.number="form.lots"> <span x-text="l.name"></span></label></template>
                    </div>
                </fieldset>

                <p class="text-sm text-slate-500 dark:text-slate-400">Aboneler zaten ücret ödemediği için kampanyaya dahil değildir. Şu an içeride olan araçlar etkilenmez.</p>

                <div class="flex justify-end gap-2">
                    <button type="button" class="btn btn-secondary" @click="formOpen = false">Vazgeç</button>
                    <button type="submit" class="btn btn-primary" :disabled="saving" x-text="saving ? 'Kaydediliyor…' : (form.id ? 'Değişiklikleri kaydet' : 'Kampanyayı oluştur')"></button>
                </div>
            </form>
        </x-modal>

        <x-modal show="removeTarget" title="Kampanyayı sil" close="removeTarget = null">
            <template x-if="removeTarget">
                <div class="mt-4 space-y-4">
                    <p class="text-sm"><b x-text="removeTarget.name"></b> silinecek. Bu işlem geri alınamaz.</p>
                    <p class="field-error" role="alert" x-show="actionError" x-text="actionError"></p>
                    <div class="flex justify-end gap-2">
                        <button type="button" class="btn btn-secondary" @click="removeTarget = null">Vazgeç</button>
                        <button type="button" class="btn btn-danger" :disabled="busy" @click="remove()">Sil</button>
                    </div>
                </div>
            </template>
        </x-modal>
    </div>
@endsection
