{{-- Oturumlar ve cihazlar --}}
<section x-data="accountSessions()" class="card p-5">
    <h2 class="font-semibold">Oturumlar ve cihazlar</h2>
    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Hesabınıza açık tarayıcılar ve mobil uygulamalar. Tanımadığınız bir oturum görürseniz kapatın ve parolanızı değiştirin.</p>

    <div x-show="notice" x-cloak class="alert-success mt-4" x-text="notice"></div>
    <div x-show="error" x-cloak class="alert-error mt-4" role="alert" x-text="error"></div>

    <p x-show="loading" class="mt-4 text-sm text-slate-500 dark:text-slate-400">Yükleniyor…</p>

    <ul class="mt-4 divide-y divide-slate-100 dark:divide-slate-800">
        <template x-for="s in items" :key="s.key">
            <li class="flex flex-wrap items-center justify-between gap-3 py-3 text-sm">
                <div class="min-w-0">
                    <p class="font-medium">
                        <span x-text="s.label"></span>
                        <span x-show="s.current" x-cloak class="badge badge-green ml-2">Bu cihaz</span>
                    </p>
                    <p class="text-xs text-slate-500 dark:text-slate-400" x-text="(s.ip ? s.ip + ' · ' : '') + 'Son etkinlik: ' + when(s.last_active_at)"></p>
                </div>
                <button type="button" x-show="!s.current" x-cloak class="link text-sm" :disabled="busyKey === s.key" @click="revoke(s)" x-text="busyKey === s.key ? 'Kapatılıyor…' : 'Oturumu kapat'"></button>
            </li>
        </template>
    </ul>

    <div x-show="others > 0" x-cloak class="mt-4 border-t border-slate-200 pt-4 dark:border-slate-800">
        <button type="button" x-show="!confirmOthers" class="btn btn-secondary" @click="confirmOthers = true">Diğer tüm oturumları kapat</button>
        <div x-show="confirmOthers" x-cloak class="flex flex-wrap items-center gap-2">
            <span class="text-sm">Bu cihaz dışındaki tüm oturumlar kapatılacak.</span>
            <button type="button" class="btn btn-danger" :disabled="busyOthers" @click="revokeOthers()" x-text="busyOthers ? 'Kapatılıyor…' : 'Evet, kapat'"></button>
            <button type="button" class="btn btn-secondary" @click="confirmOthers = false">Vazgeç</button>
        </div>
    </div>
</section>

