{{-- Bildirim tercihleri --}}
@unless ($user->isPlatformAdmin())
    <section x-data="notificationPreferences()" class="card p-5 lg:col-span-2">
        <h2 class="font-semibold">Bildirim tercihleri</h2>
        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Hangi olaylar için uygulama içi bildirim ve e-posta almak istediğinizi seçin. Güvenlik e-postaları (parola değişikliği, yeni cihazdan giriş vb.) hesabınızı korumak için her zaman gönderilir.</p>

        <div x-show="ok" x-cloak class="alert-success mt-4" x-text="ok"></div>
        <div x-show="error" x-cloak class="alert-error mt-4" role="alert" x-text="error"></div>
        <p x-show="loading" class="mt-4 text-sm text-slate-500 dark:text-slate-400">Yükleniyor…</p>

        <div class="mt-4 overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="text-left text-xs text-slate-500 dark:text-slate-400">
                    <tr>
                        <th scope="col" class="py-2 pr-4 font-medium">Kategori</th>
                        <th scope="col" class="px-4 py-2 text-center font-medium">Uygulama içi</th>
                        <th scope="col" class="px-4 py-2 text-center font-medium">E-posta</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    <template x-for="item in items" :key="item.key">
                        <tr>
                            <td class="py-3 pr-4">
                                <p class="font-medium" x-text="item.label"></p>
                                <p class="text-xs text-slate-500 dark:text-slate-400" x-text="item.description"></p>
                            </td>
                            <td class="px-4 py-3 text-center">
                                <input type="checkbox" x-model="item.in_app" @change="mark()" :disabled="!item.in_app_editable" :aria-label="item.label + ' uygulama içi bildirim'">
                            </td>
                            <td class="px-4 py-3 text-center">
                                <input type="checkbox" x-model="item.email" @change="mark()" :aria-label="item.label + ' e-posta bildirimi'">
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>

        <div class="mt-4 flex justify-end">
            <button type="button" class="btn btn-primary" :disabled="busy || !dirty" @click="save()" x-text="busy ? 'Kaydediliyor…' : 'Tercihleri kaydet'"></button>
        </div>
    </section>
@endunless
