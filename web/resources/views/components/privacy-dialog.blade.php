{{-- KVKK metni penceresi. Tarayıcının kendi <dialog> öğesi: açıkken arkadaki sayfa kullanılamaz, Esc ile kapanır.
     data-privacy-open taşıyan bağlantılar açar (resources/js/ui.js). --}}
<dialog id="privacy-dialog" class="legal-dialog" aria-labelledby="privacy-dialog-title">
    <header class="legal-dialog-head">
        <div>
            <h2 id="privacy-dialog-title" class="text-2xl font-semibold leading-tight">Gizlilik ve KVKK Aydınlatma Metni</h2>
            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Son güncelleme: {{ config('legal.updated_at') }}</p>
        </div>
        <button type="button" class="legal-dialog-close" data-dialog-close aria-label="Kapat" title="Kapat (Esc)">
            <svg class="h-6 w-6" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18" /></svg>
        </button>
    </header>
    <div class="legal-dialog-body space-y-7 leading-relaxed" tabindex="0" role="document" aria-label="Aydınlatma metni">
        @include('legal.partials.privacy-text')
    </div>
</dialog>
