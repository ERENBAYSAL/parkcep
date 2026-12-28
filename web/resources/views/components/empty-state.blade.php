@props(['text' => '', 'small' => false, 'xTextFrom' => null])
{{-- Boş durum: yan yana üç park yeri, ortadaki boş. --}}
<div {{ $attributes->class(['flex flex-col items-center justify-center px-4 text-center', $small ? 'py-6' : 'py-10']) }}>
    <svg viewBox="0 0 180 84" class="{{ $small ? 'h-14' : 'h-20' }} w-auto select-none text-slate-300 dark:text-slate-700" fill="none" aria-hidden="true">
        <path d="M4 84V4h172v80M61 4v80M119 4v80" stroke="currentColor" stroke-width="5" />
        <rect x="17" y="16" width="31" height="58" rx="9" fill="currentColor" />
        <rect x="132" y="16" width="31" height="58" rx="9" fill="currentColor" />
        <path d="M84 56V30h8.500a7.500 7.500 0 0 1 0 15H84" stroke="currentColor" stroke-width="6" />
    </svg>
    <p class="mt-4 text-sm text-slate-600 dark:text-slate-300" @if ($xTextFrom) x-text="{{ $xTextFrom }}" @endif>{{ $text }}</p>
</div>
