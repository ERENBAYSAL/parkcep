{{-- İşletme ayrıntısı: İşletmeler sayfasındaki "Ayrıntı" düğmesiyle açılır (yalnızca hesap düzeyi bilgiler). --}}
<div x-data="businessSummary()" @open-business-summary.window="open($event.detail)">
    <x-modal show="show" title="İşletme ayrıntısı" max="max-w-lg" close="show = false">
        <p x-show="loading" class="mt-4 text-sm text-slate-500 dark:text-slate-400">Yükleniyor…</p>
        <div x-show="error" x-cloak class="alert-error mt-4" role="alert" x-text="error"></div>

        <template x-if="data">
            <div class="mt-4">
                <div class="flex items-center justify-between gap-3">
                    <p class="text-base font-semibold" x-text="data.name"></p>
                    <span class="badge" :class="statusOf(data.status).cls" x-text="statusOf(data.status).label"></span>
                </div>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400" x-text="'Oluşturulma: ' + when(data.created_at) + ' · Son etkinlik: ' + (data.last_activity_at ? when(data.last_activity_at) : 'yok')"></p>

                <template x-if="data.company">
                    <dl class="mt-5 grid grid-cols-[auto_1fr] gap-x-4 gap-y-2 text-sm">
                        <dt class="text-slate-500 dark:text-slate-400">Şirket türü</dt><dd x-text="data.company.type"></dd>
                        <dt class="text-slate-500 dark:text-slate-400">Vergi dairesi</dt><dd x-text="data.company.tax_office"></dd>
                        <dt class="text-slate-500 dark:text-slate-400">Vergi numarası</dt><dd x-text="data.company.tax_number"></dd>
                        <dt class="text-slate-500 dark:text-slate-400">Telefon</dt><dd x-text="data.company.phone"></dd>
                        <dt class="text-slate-500 dark:text-slate-400">E-posta</dt><dd class="break-all"><span x-text="data.company.email"></span> <span class="badge" :class="data.admin_email_verified ? 'badge-green' : 'badge-amber'" x-text="data.admin_email_verified ? 'Doğrulandı' : 'Doğrulanmadı'"></span></dd>
                        <dt class="text-slate-500 dark:text-slate-400">Adres</dt><dd x-text="data.company.address"></dd>
                    </dl>
                </template>

                <dl class="mt-5 grid grid-cols-2 gap-3 text-sm">
                    <div class="rounded-lg bg-slate-50 p-3 dark:bg-slate-800/60"><dt class="text-xs text-slate-500 dark:text-slate-400">Otopark</dt><dd class="text-xl font-semibold" x-text="data.lots"></dd></div>
                    <div class="rounded-lg bg-slate-50 p-3 dark:bg-slate-800/60"><dt class="text-xs text-slate-500 dark:text-slate-400">Park yeri</dt><dd class="text-xl font-semibold" x-text="data.spots"></dd></div>
                    <div class="rounded-lg bg-slate-50 p-3 dark:bg-slate-800/60"><dt class="text-xs text-slate-500 dark:text-slate-400">Yönetici</dt><dd class="text-xl font-semibold" x-text="data.admins"></dd></div>
                    <div class="rounded-lg bg-slate-50 p-3 dark:bg-slate-800/60"><dt class="text-xs text-slate-500 dark:text-slate-400">Personel</dt><dd class="text-xl font-semibold" x-text="data.active_staff + ' / ' + data.staff"></dd><p class="text-xs text-slate-500 dark:text-slate-400">aktif / toplam</p></div>
                </dl>

                <div class="mt-4 space-y-2 text-sm">
                    <p class="flex items-center justify-between"><span>İki aşamalı doğrulaması olmayan yönetici</span><span class="badge" :class="data.admins_without_two_factor > 0 ? 'badge-amber' : 'badge-green'" x-text="data.admins_without_two_factor"></span></p>
                    <p class="flex items-center justify-between"><span>Aktivasyon bekleyen yönetici</span><span class="badge" :class="data.pending_activations > 0 ? 'badge-amber' : 'badge-green'" x-text="data.pending_activations"></span></p>
                </div>

                <p class="mt-4 text-xs text-slate-500 dark:text-slate-400">Platform yöneticisi işletmenin gelir, işlem ve rezervasyon verilerini görmez; yalnızca hesap düzeyindeki bilgiler gösterilir.</p>

                <div class="mt-5 flex justify-end">
                    <button type="button" class="btn btn-secondary" @click="show = false">Kapat</button>
                </div>
            </div>
        </template>
    </x-modal>
</div>
