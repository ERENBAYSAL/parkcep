@extends('layouts.guest')

@section('title', 'Kurtarma kodları')

@section('content')
    <div x-data="recoveryCodes(@js($codes))">
        <h2 class="text-4xl font-semibold">Kurtarma kodları</h2>
        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">İki aşamalı doğrulama etkinleştirildi. Telefonunuza erişemezseniz bu kodlardan biriyle giriş yapabilirsiniz.</p>

        <div class="alert-warning mt-4">Bu kodları bir daha göremezsiniz. Güvenli bir yere kaydedin. Her kod yalnızca bir kez kullanılabilir.</div>

        <ul class="mt-4 grid grid-cols-2 gap-2">
            <template x-for="code in codes" :key="code">
                <li class="rounded-lg bg-slate-100 px-3 py-2 text-center font-mono text-sm dark:bg-slate-800" x-text="code"></li>
            </template>
        </ul>

        <div class="mt-4 flex gap-2">
            <button type="button" class="btn btn-secondary flex-1" @click="copy()" x-text="copied ? 'Kopyalandı' : 'Kopyala'"></button>
            <button type="button" class="btn btn-secondary flex-1" @click="download()">İndir (.txt)</button>
        </div>

        <label class="mt-5 flex items-start gap-2 text-sm">
            <input type="checkbox" x-model="saved" class="mt-0.5 h-4 w-4 rounded border-slate-300">
            <span>Kodları güvenli bir yere kaydettim.</span>
        </label>

        <a href="{{ route('dashboard') }}" class="btn btn-primary mt-4 w-full" :class="!saved && 'pointer-events-none opacity-60'" :aria-disabled="!saved">Panele devam et</a>
    </div>
@endsection
