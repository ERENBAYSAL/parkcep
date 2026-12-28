{{-- Birden fazla otopark varsa seçici gösterir. Üst bileşen lotPicker() ile birleştirilmiş olmalıdır. --}}
<div x-show="lots.length > 1" x-cloak class="flex items-center gap-2">
    <label for="lot-picker" class="text-sm text-slate-500 dark:text-slate-400">Otopark</label>
    <select id="lot-picker" class="input w-auto" @change="selectLot(Number($event.target.value))">
        <template x-for="l in lots" :key="l.id">
            <option :value="l.id" x-text="l.name" :selected="l.id === lotId"></option>
        </template>
    </select>
</div>
