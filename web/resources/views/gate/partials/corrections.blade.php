{{-- Tamamlanmış işlem düzeltme penceresi: gatePage + correctionTools kapsamında çalışır. --}}
<x-modal show="corr.open" title="İşlem düzeltme" max="max-w-2xl" close="closeCorrection()">
    <template x-if="corr.session">
        <div class="mt-3 space-y-4">
            <div>
                <p><span class="plate plate-lg" x-text="corr.session.plate_formatted"></span></p>
                <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400" x-text="(corr.session.parking_spot ? corr.session.parking_spot.code + ' · ' : '') + 'Kayıtlı: giriş ' + when(corr.session.entry_at) + ' · çıkış ' + (corr.session.exit_at ? when(corr.session.exit_at) : '—') + ' · ücret ' + (corr.session.fee ? corr.session.fee.formatted : '—')"></p>
            </div>

            <div class="alert-warning">Asıl işlem ve ödeme kaydı <b>hiçbir zaman değişmez</b>. Düzeltme, gerekçesiyle ayrı bir kayıt olarak eklenir ve geri alınamaz; ücret farkı gelir raporunda “Düzeltme” satırı olarak görünür.</div>

            <div x-show="corr.error" x-cloak class="alert-error" role="alert" x-text="corr.error"></div>
            <div x-show="corr.ok" x-cloak class="alert-success" x-text="corr.ok"></div>
            <p x-show="corr.loading" class="text-sm text-slate-500 dark:text-slate-400">Yükleniyor…</p>

            {{-- Geçerli değerler --}}
            <template x-if="corr.state">
                <dl class="grid gap-3 rounded-lg border border-slate-200 p-4 text-sm sm:grid-cols-2 dark:border-slate-700">
                    <div><dt class="text-xs text-slate-500 dark:text-slate-400">Geçerli giriş</dt><dd class="font-medium" x-text="when(corr.state.entry_at)"></dd></div>
                    <div><dt class="text-xs text-slate-500 dark:text-slate-400">Geçerli çıkış</dt><dd class="font-medium" x-text="when(corr.state.exit_at)"></dd></div>
                    <div><dt class="text-xs text-slate-500 dark:text-slate-400">Süre</dt><dd class="font-medium" x-text="corr.state.duration_minutes + ' dk'"></dd></div>
                    <div><dt class="text-xs text-slate-500 dark:text-slate-400">Geçerli ücret</dt><dd class="font-medium" x-text="corr.state.fee_formatted"></dd></div>
                    <div><dt class="text-xs text-slate-500 dark:text-slate-400">Ödeme yöntemi</dt><dd class="font-medium" x-text="corr.state.payment_method ? corrMethodLabel(corr.state.payment_method) : 'Ödeme kaydı yok'"></dd></div>
                    <div><dt class="text-xs text-slate-500 dark:text-slate-400">Düzeltme sayısı</dt><dd class="font-medium" x-text="corr.state.corrections_count"></dd></div>
                </dl>
            </template>

            {{-- Geçmiş --}}
            <div x-show="corr.history.length > 0" x-cloak>
                <p class="label">Düzeltme geçmişi</p>
                <ul class="divide-y divide-slate-100 rounded-lg border border-slate-200 text-sm dark:divide-slate-800 dark:border-slate-800">
                    <template x-for="h in corr.history" :key="h.id">
                        <li class="px-4 py-3">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <span class="font-medium" x-text="corrTypeLabel(h.type)"></span>
                                <span class="text-xs text-slate-500 dark:text-slate-400" x-text="when(h.created_at) + (h.created_by ? ' · ' + h.created_by.name : '')"></span>
                            </div>
                            <p class="mt-1 text-slate-600 dark:text-slate-300" x-text="h.reason"></p>
                            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400" x-show="h.type !== 'payment_method'" x-text="'Ücret: ' + (h.fee_before_kurus / 100).toLocaleString('tr-TR', { style: 'currency', currency: 'TRY' }) + ' → ' + (h.fee_after_kurus / 100).toLocaleString('tr-TR', { style: 'currency', currency: 'TRY' }) + ' (fark ' + h.delta_formatted + (h.settlement_method ? ', ' + corrMethodLabel(h.settlement_method) : '') + ')'"></p>
                            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400" x-show="h.type === 'payment_method'" x-text="'Yöntem: ' + corrMethodLabel(h.before.method) + ' → ' + corrMethodLabel(h.after.method)"></p>
                        </li>
                    </template>
                </ul>
            </div>

            {{-- Yeni düzeltme (yalnızca işletme yöneticisi) --}}
            <form x-show="corr.canCorrect" x-cloak @submit.prevent="saveCorrection()" class="space-y-4 border-t border-slate-200 pt-4 dark:border-slate-800">
                <p class="font-semibold">Yeni düzeltme</p>

                <div class="flex w-full rounded-lg border border-slate-200 p-0.5 text-sm dark:border-slate-700" role="group" aria-label="Düzeltme türü">
                    <template x-for="(label, key) in { times: 'Giriş / çıkış saati', fee: 'Ücret', payment_method: 'Ödeme yöntemi' }" :key="key">
                        <button type="button" class="flex-1 rounded-md px-2 py-1.5 font-medium transition" :class="corr.type === key ? 'bg-indigo-600 text-white dark:bg-indigo-500' : 'text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800'" @click="setCorrectionType(key)" x-text="label"></button>
                    </template>
                </div>

                <div x-show="corr.type === 'times'" class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="c-entry" class="label">Giriş zamanı (Türkiye saati)</label>
                        <input id="c-entry" type="datetime-local" x-model="corr.form.entry_at" @input="corr.preview = null" class="input" :class="ce('entry_at') && 'input-error'">
                        <p class="field-error" x-show="ce('entry_at')" x-text="ce('entry_at')"></p>
                    </div>
                    <div>
                        <label for="c-exit" class="label">Çıkış zamanı (Türkiye saati)</label>
                        <input id="c-exit" type="datetime-local" x-model="corr.form.exit_at" @input="corr.preview = null" class="input" :class="ce('exit_at') && 'input-error'">
                        <p class="field-error" x-show="ce('exit_at')" x-text="ce('exit_at')"></p>
                    </div>
                    <p class="text-xs text-slate-500 dark:text-slate-400 sm:col-span-2">Ücret, işlemin girişteki tarifesiyle yeniden hesaplanır. Abonelikli işlemlerde süre düzeltmesi yapılamaz; ücret düzeltmesini kullanın.</p>
                </div>

                <div x-show="corr.type === 'fee'">
                    <label for="c-fee" class="label">Doğru ücret (TL)</label>
                    <input id="c-fee" type="text" inputmode="decimal" x-model="corr.form.fee" @input="corr.preview = null" class="input" :class="ce('fee_kurus') && 'input-error'">
                    <p class="field-error" x-show="ce('fee_kurus')" x-text="ce('fee_kurus')"></p>
                </div>

                <div x-show="corr.type === 'payment_method'">
                    <label for="c-method" class="label">Doğru ödeme yöntemi</label>
                    <select id="c-method" x-model="corr.form.payment_method" @change="corr.preview = null" class="input" :class="ce('payment_method') && 'input-error'">
                        <option value="cash">Nakit</option>
                        <option value="card">Kart</option>
                    </select>
                    <p class="field-error" x-show="ce('payment_method')" x-text="ce('payment_method')"></p>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Alınan tutar eski yöntemden yenisine taşınır; toplam gelir değişmez.</p>
                </div>

                <div>
                    <label for="c-reason" class="label">Gerekçe</label>
                    <textarea id="c-reason" rows="2" maxlength="255" x-model="corr.form.reason" class="input" :class="ce('reason') && 'input-error'" placeholder="Örn. Çıkış saati yanlış girildi"></textarea>
                    <p class="field-error" x-show="ce('reason')" x-text="ce('reason')"></p>
                </div>

                {{-- Önizleme --}}
                <div x-show="corr.preview" x-cloak class="rounded-lg bg-slate-50 p-4 text-sm dark:bg-slate-800/60">
                    <template x-if="corr.preview">
                        <div class="space-y-2">
                            <p x-show="corr.preview.type !== 'payment_method'">
                                Ücret: <b x-text="(corr.preview.fee_before_kurus / 100).toLocaleString('tr-TR', { style: 'currency', currency: 'TRY' })"></b>
                                → <b x-text="(corr.preview.fee_after_kurus / 100).toLocaleString('tr-TR', { style: 'currency', currency: 'TRY' })"></b>
                                (fark <b x-text="corr.preview.delta_formatted"></b>)
                            </p>
                            <p x-show="corr.preview.type === 'payment_method'">Ödeme yöntemi: <b x-text="corrMethodLabel(corr.preview.before.method)"></b> → <b x-text="corrMethodLabel(corr.preview.after.method)"></b></p>

                            <div x-show="corr.preview.needs_settlement">
                                <label for="c-settle" class="label" x-text="corr.preview.delta_kurus < 0 ? 'İade hangi yöntemle yapıldı?' : 'Ek tahsilat hangi yöntemle alındı?'"></label>
                                <select id="c-settle" x-model="corr.form.settlement_method" class="input w-48" :class="ce('settlement_method') && 'input-error'">
                                    <option value="cash">Nakit</option>
                                    <option value="card">Kart</option>
                                </select>
                                <p class="field-error" x-show="ce('settlement_method')" x-text="ce('settlement_method')"></p>
                                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Yalnızca kayıt altına alınır; sistem gerçek para hareketi yapmaz.</p>
                            </div>
                        </div>
                    </template>
                </div>

                <div class="flex flex-wrap justify-end gap-2">
                    <button type="button" class="btn btn-secondary" @click="closeCorrection()">Kapat</button>
                    <button type="button" class="btn btn-secondary" :disabled="corr.busy" @click="previewCorrection()">Önizle</button>
                    <button type="submit" class="btn btn-primary" :disabled="corr.busy || !corr.preview" x-text="corr.busy ? 'İşleniyor…' : 'Düzeltmeyi kaydet'"></button>
                </div>
            </form>

            <div x-show="!corr.canCorrect" x-cloak class="flex justify-end">
                <button type="button" class="btn btn-secondary" @click="closeCorrection()">Kapat</button>
            </div>
        </div>
    </template>
</x-modal>
