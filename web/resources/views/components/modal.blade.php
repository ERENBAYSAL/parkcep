@props(['show', 'title', 'max' => 'max-w-md', 'close' => null])
@php($closeExpr = $close ?: $show.' = false')
<div x-show="{{ $show }}" x-cloak x-transition.opacity.duration.200ms class="fixed inset-0 z-50 flex items-center justify-center p-4" @keydown.escape.window="{{ $closeExpr }}">
    <div class="absolute inset-0 bg-slate-950/60 backdrop-blur-sm" @click="{{ $closeExpr }}"></div>
    <div class="card relative max-h-[90vh] w-full {{ $max }} overflow-y-auto p-6" role="dialog" aria-modal="true" tabindex="-1" x-dialog="{{ $show }}" aria-label="{{ $title }}">
        <div class="flex items-start justify-between gap-4">
            <h2 class="text-2xl font-semibold">{{ $title }}</h2>
            <button type="button" class="-mr-2 -mt-1 shrink-0 rounded-lg p-2.5 text-slate-500 dark:text-slate-400 transition hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-slate-800 dark:hover:text-slate-200" aria-label="Kapat" title="Kapat (Esc)" @click="{{ $closeExpr }}">
                <svg class="h-5 w-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18" /></svg>
            </button>
        </div>
        {{ $slot }}
    </div>
</div>
