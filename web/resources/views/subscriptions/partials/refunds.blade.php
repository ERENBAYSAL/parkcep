{{-- Abonelik iade kuralı ve iade kayıtları: subscriptionsPage + refundTools kapsamında çalışır. --}}
<div x-show="lotId !== null" x-cloak class="mt-6 space-y-4">
    {{-- İade kuralı --}}
    <section class="card p-5">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h2 class="font-semibold">İade kuralı</h2>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Abonelik iptal edildiğinde uygulanır. Kural iptal anında kayda kopyalanır; sonradan değiştirmek eski iade kayıtlarını etkilemez.</p>
            </div>
            <span class="badge badge-gray" x-text="refundRuleText()"></span>
        </div>

        <form @submit.prevent="saveRefundSettings()" class="mt-4 grid items-end gap-4 sm:grid-cols-3">
            <div x-show="refundSettings.error" x-cloak class="alert-error sm:col-span-3" role="alert" x-text="refundSettings.error"></div>
            <div x-show="refundSettings.ok" x-cloak class="alert-success sm:col-span-3" x-text="refundSettings.ok"></div>

            <div>
                <label for="rf-mode" class="label">Kural</label>
                <select id="rf-mode" x-model="refundSettings.mode" class="input" :class="refundErr('mode') && 'input-error'">
                    <template x-for="m in modes" :key="m.key">
                        <option :value="m.key" x-text="m.label"></option>
                    </template>
                </select>
                <p class="field-error" x-show="refundErr('mode')" x-text="refundErr('mode')"></p>
            </div>

            <div x-show="refundSettings.mode !== 'none'">
                <label for="rf-percent" class="label" x-text="refundSettings.mode === 'prorated' ? 'Oran (%)' : 'İade oranı (%)'"></label>
                <input id="rf-percent" type="number" min="0" max="100" x-model="refundSettings.percent" class="input" :class="refundErr('percent') && 'input-error'">
                <p class="field-error" x-show="refundErr('percent')" x-text="refundErr('percent')"></p>
            </div>

            <button type="submit" class="btn btn-primary" :disabled="refundSettings.busy" x-text="refundSettings.busy ? 'Kaydediliyor…' : 'Kuralı kaydet'"></button>

            <p class="text-xs text-slate-500 dark:text-slate-400 sm:col-span-3">
                <b>Sabit oranlı:</b> ödenen tutarın seçilen yüzdesi iade edilir (%100 = tam iade).
                <b>Kullanılmayan süre oranında:</b> abonelik süresinin kullanılmayan kısmı kadar, seçilen yüzdeyle çarpılarak iade edilir; başlamamış abonelik tamamen kullanılmamış sayılır.
                İadeden arta kalan tutar “iptal kesintisi” olarak gelire eklenir.
            </p>
        </form>
    </section>

    {{-- İade kayıtları --}}
    <section class="card overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-3 px-5 pt-4">
            <div>
                <h2 class="font-semibold">İade kayıtları</h2>
                <p class="text-xs text-slate-500 dark:text-slate-400">Her abonelik iptali için bir kayıt tutulur. Sistem para hareketi yapmaz; parayı iade ettiğinizde “İadeyi yaptım” ile işaretleyin.</p>
            </div>

            <div class="flex gap-1">
                <template x-for="f in [['pending', 'Bekleyen'], ['completed', 'Yapılan'], ['not_eligible', 'İade yok'], ['all', 'Tümü']]" :key="f[0]">
                    <button type="button" @click="setRefundFilter(f[0])" :class="refundFilter === f[0] ? 'bg-indigo-50 text-indigo-700 dark:bg-indigo-500/10 dark:text-indigo-300' : 'text-slate-500 hover:text-slate-700 dark:text-slate-400 dark:hover:text-slate-200'" class="rounded-lg px-3 py-1.5 text-sm font-medium" x-text="f[1]"></button>
                </template>
            </div>
        </div>

        <div x-show="refundNotice" x-cloak class="alert-success m-5 flex items-center justify-between gap-3">
            <span x-text="refundNotice"></span>
            <button type="button" class="link text-sm" @click="refundNotice = ''">Kapat</button>
        </div>
        <div x-show="refundsError" x-cloak class="alert-error m-5" role="alert" x-text="refundsError"></div>

        <div class="mt-3 overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 text-left text-xs text-slate-500 dark:bg-slate-900/60 dark:text-slate-400">
                    <tr>
                        <th scope="col" class="px-5 py-3 font-medium">Tarih</th>
                        <th scope="col" class="px-5 py-3 font-medium">Plaka</th>
                        <th scope="col" class="px-5 py-3 font-medium">Müşteri</th>
                        <th scope="col" class="px-5 py-3 font-medium">Satış</th>
                        <th scope="col" class="px-5 py-3 font-medium">İade</th>
                        <th scope="col" class="px-5 py-3 font-medium">Kesinti</th>
                        <th scope="col" class="px-5 py-3 font-medium">Durum</th>
                        <th scope="col" class="cell-actions px-5 py-3 text-right font-medium">İşlem</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    <template x-if="refundsLoading">
                        <tr><td colspan="8" class="px-5 py-8 text-center text-slate-500 dark:text-slate-400">Yükleniyor…</td></tr>
                    </template>

                    <template x-for="r in refunds" :key="r.id">
                        <tr>
                            <td class="whitespace-nowrap px-5 py-3 text-slate-500 dark:text-slate-400" x-text="refundWhen(r.created_at)"></td>
                            <td class="whitespace-nowrap px-5 py-3"><span class="plate" x-text="refundPlate(r)"></span></td>
                            <td class="px-5 py-3" x-text="r.subscription && r.subscription.customer ? r.subscription.customer.name : '—'"></td>
                            <td class="whitespace-nowrap px-5 py-3" x-text="r.price_formatted"></td>
                            <td class="whitespace-nowrap px-5 py-3 font-medium" x-text="r.refund_formatted"></td>
                            <td class="whitespace-nowrap px-5 py-3 text-slate-500 dark:text-slate-400" x-text="r.retained_formatted"></td>
                            <td class="px-5 py-3">
                                <span class="badge" :class="refundStatus(r).cls" x-text="refundStatus(r).label"></span>
                                <p x-show="r.status === 'completed'" x-cloak class="mt-1 text-xs text-slate-500 dark:text-slate-400" x-text="methodLabel(r.completed_method) + ' · ' + refundWhen(r.completed_at)"></p>
                            </td>
                            <td class="cell-actions whitespace-nowrap px-5 py-3 text-right">
                                <button type="button" x-show="r.status === 'pending'" x-cloak class="link text-sm" @click="openComplete(r)">İadeyi yaptım</button>
                            </td>
                        </tr>
                    </template>

                    <template x-if="!refundsLoading && !refundsError && refunds.length === 0">
                        <tr><td colspan="8" class="px-5 py-8 text-center text-slate-500 dark:text-slate-400">Bu filtrede iade kaydı yok.</td></tr>
                    </template>
                </tbody>
            </table>
        </div>

        <div x-show="refundMeta.last_page > 1" x-cloak class="flex items-center justify-between border-t border-slate-200 px-5 py-3 text-sm dark:border-slate-800">
            <span class="text-slate-500 dark:text-slate-400" x-text="'Sayfa ' + refundMeta.current_page + ' / ' + refundMeta.last_page"></span>
            <div class="flex gap-2">
                <button type="button" class="btn btn-secondary px-3 py-1.5" :disabled="refundMeta.current_page <= 1 || refundsLoading" @click="loadRefunds(refundMeta.current_page - 1)">Önceki</button>
                <button type="button" class="btn btn-secondary px-3 py-1.5" :disabled="refundMeta.current_page >= refundMeta.last_page || refundsLoading" @click="loadRefunds(refundMeta.current_page + 1)">Sonraki</button>
            </div>
        </div>
    </section>
</div>

{{-- İadeyi yaptım --}}
<x-modal show="completeTarget" title="İadeyi yaptım" close="completeTarget = null">
    <template x-if="completeTarget">
        <form @submit.prevent="completeRefund()" class="mt-4 space-y-4">
            <p class="text-sm text-slate-600 dark:text-slate-300">
                <span class="plate" x-text="refundPlate(completeTarget)"></span> için
                <b x-text="completeTarget.refund_formatted"></b> iade edildi olarak işaretlenecek. Bu işlem geri alınamaz; sistem para hareketi yapmaz.
            </p>

            <div>
                <label for="cp-method" class="label">İade yöntemi</label>
                <select id="cp-method" x-model="completeMethod" class="input">
                    <option value="cash">Nakit</option>
                    <option value="card">Kart</option>
                </select>
            </div>

            <div>
                <label for="cp-note" class="label">Not <span class="font-normal text-slate-500 dark:text-slate-400">(ops.)</span></label>
                <input id="cp-note" type="text" maxlength="255" x-model="completeNote" class="input">
            </div>

            <p class="field-error" x-show="completeError" x-text="completeError"></p>

            <div class="flex justify-end gap-2">
                <button type="button" class="btn btn-secondary" @click="completeTarget = null">Vazgeç</button>
                <button type="submit" class="btn btn-primary" :disabled="completeBusy" x-text="completeBusy ? 'Kaydediliyor…' : 'İade yapıldı olarak işaretle'"></button>
            </div>
        </form>
    </template>
</x-modal>
