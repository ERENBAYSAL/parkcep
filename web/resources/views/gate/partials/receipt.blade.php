{{-- Giriş/çıkış fişi: gatePage + handoverTools kapsamında çalışır. Yazdırma: resources/js/receipt-print.js --}}
<x-modal show="rc.open" title="Fiş" max="max-w-sm" close="closeReceipt()">
    <div class="mt-3">
        <p x-show="rc.loading" class="text-sm text-slate-500 dark:text-slate-400">Fiş hazırlanıyor…</p>
        <div x-show="rc.error" x-cloak class="alert-error" role="alert" x-text="rc.error"></div>

        <template x-if="rc.data">
            <div>
                <div class="receipt mx-auto max-w-[80mm] rounded-lg border border-slate-300 bg-white p-4 text-[13px] leading-5 text-slate-900">
                    <div class="text-center">
                        <x-brand class="mx-auto mb-1.5 h-9 w-9" />
                        <p class="text-base font-bold" x-text="rc.data.business"></p>
                        <p x-text="rc.data.lot"></p>
                        <p x-show="rc.data.address" x-cloak class="text-[11px]" x-text="rc.data.address"></p>
                    </div>

                    <hr>
                    <p class="text-center text-sm font-bold tracking-wide" x-text="rc.data.type === 'entry' ? 'GİRİŞ FİŞİ' : 'ÇIKIŞ FİŞİ'"></p>
                    <p class="text-center" x-text="'Fiş No: ' + rc.data.number"></p>
                    <hr>

                    <div class="space-y-0.5">
                        <template x-for="r in receiptRows()" :key="r[0]">
                            <div class="flex justify-between gap-3">
                                <span class="shrink-0 text-slate-600" x-text="r[0]"></span>
                                <span class="text-right font-semibold" x-text="r[1]"></span>
                            </div>
                        </template>
                    </div>

                    <template x-if="rc.data.type === 'entry' && rc.code">
                        <div>
                            <hr>
                            <p class="text-center text-[11px] font-bold tracking-wide">TESLİM KODU</p>
                            <p class="text-center text-3xl font-bold tracking-[0.3em]" x-text="rc.code"></p>
                            <p class="text-center text-[11px]">Aracı teslim alırken bu kodu söyleyin. Kodu kimseyle paylaşmayın.</p>
                        </div>
                    </template>
                    <p x-show="rc.data.type === 'entry' && !rc.code && rc.data.has_pickup_code" x-cloak class="mt-2 text-center text-[11px]">Teslim kodu giriş sırasında verilmiştir.</p>

                    <hr>
                    <p class="text-center text-[11px]" x-text="'Doğrulama: ' + rc.data.verify_code"></p>
                    <p class="text-center text-[11px]" x-text="receiptWhen(rc.data.issued_at) + ((rc.data.type === 'exit' ? rc.data.staff.exit : rc.data.staff.entry) ? ' · ' + (rc.data.type === 'exit' ? rc.data.staff.exit : rc.data.staff.entry) : '')"></p>
                </div>

                <div class="no-print mt-4 flex justify-end gap-2">
                    <button type="button" class="btn btn-secondary" @click="closeReceipt()">Kapat</button>
                    <button type="button" class="btn btn-primary" @click="printReceipt()">Yazdır</button>
                </div>
            </div>
        </template>
    </div>
</x-modal>
