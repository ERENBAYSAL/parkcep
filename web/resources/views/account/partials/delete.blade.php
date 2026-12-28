{{-- Hesabı sil --}}
<section x-data="accountDeletion()" class="card border-rose-200 p-5 dark:border-rose-500/30 lg:col-span-2">
    <h2 class="font-semibold text-rose-700 dark:text-rose-300">Hesabı sil</h2>

    @if ($user->isCustomer())
        <p class="mt-1 max-w-3xl text-sm text-slate-600 dark:text-slate-300">
            Hesabınızı sildiğinizde adınız ve e-posta adresiniz silinir, araçlarınız ve teslim yetkilileriniz hesabınızdan kaldırılır, tüm oturumlarınız kapanır. Bu işlem geri alınamaz.
            Otoparkların yasal kayıtları (park işlemleri, ödemeler, plaka) işletmelerde saklanmaya devam eder. Ayrıntılar için <a href="{{ route('legal.privacy') }}" class="link" data-privacy-open>Gizlilik ve KVKK Aydınlatma Metni</a>’ne bakın.
            Aktif rezervasyonunuz, aboneliğiniz veya otoparkta aracınız varken hesap silinemez.
        </p>
        <div class="mt-4">
            <button type="button" class="btn btn-danger" @click="reset()">Hesabımı sil</button>
        </div>

        <x-modal show="open" title="Hesabı sil" close="open = false">
            <form @submit.prevent="submit()" class="mt-4 space-y-4">
                <p class="text-sm text-slate-600 dark:text-slate-300">Devam etmek için parolanızı girin. Hesabınız kalıcı olarak kapatılacak.</p>

                <div x-show="error" x-cloak class="alert-error" role="alert">
                    <p x-text="error"></p>
                    <p x-show="blockerText" x-cloak class="mt-1 text-sm font-semibold" x-text="'Açık işler: ' + blockerText"></p>
                </div>

                <div>
                    <label for="del-password" class="label">Parola</label>
                    <input id="del-password" type="password" x-model="password" autocomplete="current-password" class="input">
                </div>

                <div class="flex justify-end gap-2">
                    <button type="button" class="btn btn-secondary" @click="open = false">Vazgeç</button>
                    <button type="submit" class="btn btn-danger" :disabled="busy || !password" x-text="busy ? 'Siliniyor…' : 'Hesabımı kalıcı olarak sil'"></button>
                </div>
            </form>
        </x-modal>
    @else
        <p class="mt-1 max-w-3xl text-sm text-slate-600 dark:text-slate-300">
            İşletme ve platform hesapları buradan silinemez; kayıtların bütünlüğü için hesabınızı yöneticiniz kapatır. Hesabınızı kapatmak istiyorsanız yöneticinizle iletişime geçin.
        </p>
    @endif
</section>

@if ($user->isCustomer())
    <x-privacy-dialog />
@endif
