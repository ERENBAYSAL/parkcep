{{-- CSV ile park yeri yükleme (Toplu ekle düğmesinin yanındaki "CSV ile yükle" ile açılır) --}}
<div x-data="spotImport({{ $lot->id }})" @open-spot-import.window="show()">
    <x-modal show="open" title="CSV ile park yeri yükle" max="max-w-xl" close="open = false">
        <div class="mt-4 space-y-4 text-sm">
            <p class="text-slate-600 dark:text-slate-300">
                İlk satır başlık olmalı: <code>code</code> (zorunlu), <code>grid_row</code> ve <code>grid_col</code> (isteğe bağlı, plandaki konum).
                Virgül veya noktalı virgül ayırıcı kabul edilir; en fazla 500 satır. Tek bir satır hatalıysa <b>hiçbir park yeri eklenmez</b>.
            </p>

            <button type="button" class="link" @click="downloadTemplate()">Örnek dosyayı indir</button>

            <div>
                <label for="si-file" class="label">CSV dosyası</label>
                <input id="si-file" type="file" accept=".csv,text/csv,text/plain" @change="pick($event)" class="input">
            </div>

            <div x-show="error" x-cloak class="alert-error" role="alert" x-text="error"></div>

            <div x-show="preview" x-cloak class="alert-success">
                <span x-text="preview ? preview.valid + ' satır geçerli, içe aktarmaya hazır.' : ''"></span>
            </div>

            <div x-show="problems.length" x-cloak>
                <p class="font-semibold text-rose-700 dark:text-rose-300" x-text="problemCount + ' satırda hata var; hiçbir park yeri eklenmedi.'"></p>
                <ul class="mt-2 max-h-48 space-y-1 overflow-y-auto text-xs">
                    <template x-for="p in problems" :key="p.line + p.message">
                        <li><span class="font-mono font-semibold" x-text="p.line + '. satır:'"></span> <span x-text="p.message"></span></li>
                    </template>
                </ul>
            </div>

            <div class="flex justify-end gap-2">
                <button type="button" class="btn btn-secondary" @click="open = false">Vazgeç</button>
                <button type="button" class="btn btn-primary" :disabled="busy || !preview || problems.length > 0" @click="run()" x-text="busy ? 'İşleniyor…' : 'İçe aktar'"></button>
            </div>
        </div>
    </x-modal>
</div>
