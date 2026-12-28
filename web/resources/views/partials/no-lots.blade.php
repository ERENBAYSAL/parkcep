<div x-show="!lotsLoading && lots.length === 0 && !lotsError" x-cloak class="card mt-5 p-10 text-center">
    <p class="font-medium">Görüntülenecek otopark yok</p>
    <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Önce Otoparklar sayfasından bir otopark ekleyin veya size bir otopark atanmasını isteyin.</p>
    <a href="{{ route('parking-lots.index') }}" class="link mt-4 inline-block text-sm">Otoparklara git →</a>
</div>
