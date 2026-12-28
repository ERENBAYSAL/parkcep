{{-- Sayfa çizilmeden önce temayı uygular: açılışta açık/koyu geçişi (yanıp sönme) olmaz. --}}
<script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
    (function () {
        try {
            var saved = localStorage.getItem('theme');
            var dark = saved === 'dark' || ((saved === null || saved === 'system') && window.matchMedia('(prefers-color-scheme: dark)').matches);
            document.documentElement.classList.toggle('dark', dark);
        } catch (e) {}
    })();
</script>
