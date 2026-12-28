{{-- Rezervasyon QR'ı okutma: kamera, USB okuyucu veya yapıştırma (qr-scan.js) --}}
<x-modal show="scan.open" title="Rezervasyon QR’ı" max="max-w-md" close="closeScan()">
    <form @submit.prevent="submitScan()" class="mt-4 space-y-4">
        <div class="scan-view" x-show="scan.camera === 'on' || scan.camera === 'starting'">
            <video x-ref="scanVideo" muted playsinline></video>
            <p x-show="scan.camera === 'starting'">Kamera açılıyor. Tarayıcı sorarsa izin verin.</p>
        </div>
        <p x-show="scan.camera === 'none'" x-cloak class="alert-warning">Kamera kullanılamıyor. QR okuyucu cihazla okutabilir veya kodu yapıştırabilirsiniz.</p>

        <div>
            <label for="scan-code" class="label">Kod</label>
            <input id="scan-code" x-ref="scanCode" type="text" x-model="scan.code" autocomplete="off" spellcheck="false" placeholder="PKY1.…" class="input font-mono text-sm" :class="scan.error && 'input-error'">
            <p class="field-error" role="alert" x-show="scan.error" x-cloak x-text="scan.error"></p>
        </div>

        <p class="text-sm text-slate-500 dark:text-slate-400">Müşteri bu kodu uygulamada “Rezervasyonlarım” sayfasında bulur. Kod okununca plaka ve park yeri kendiliğinden gelir.</p>

        <button type="submit" class="btn btn-primary w-full" :disabled="scan.busy" x-text="scan.busy ? 'Doğrulanıyor…' : 'Kodu doğrula'"></button>
    </form>
</x-modal>
