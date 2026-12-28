@props(['name', 'size' => 'h-5 w-5'])
<svg class="{{ $size }}" {{ $attributes }} xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    @switch($name)
        @case('dashboard')
            <rect x="3.5" y="3.5" width="7" height="7" rx="1.5" /><rect x="13.5" y="3.5" width="7" height="7" rx="1.5" /><rect x="3.5" y="13.5" width="7" height="7" rx="1.5" /><rect x="13.5" y="13.5" width="7" height="7" rx="1.5" />
            @break
        @case('building')
            <path d="M4 20V5.5A1.5 1.5 0 0 1 5.5 4h8A1.5 1.5 0 0 1 15 5.5V20M15 9h3.5a1.5 1.5 0 0 1 1.5 1.5V20M3 20h18M8 8h3M8 12h3M8 16h3" />
            @break
        @case('parking')
            <rect x="3.5" y="3.5" width="17" height="17" rx="3" /><path d="M9.5 16.5v-9h3.25a2.75 2.75 0 0 1 0 5.5H9.5" />
            @break
        @case('car')
            <path d="M5 16v-3l1.5-4.5A2 2 0 0 1 8.4 7h7.2a2 2 0 0 1 1.9 1.5L19 13v3M5 16h14M5 16v2.5M19 16v2.5M7.5 13h.01M16.5 13h.01" />
            @break
        @case('cash')
            <rect x="3" y="6.5" width="18" height="11" rx="2" /><circle cx="12" cy="12" r="2.5" /><path d="M6.5 12h.01M17.5 12h.01" />
            @break
        @case('calendar')
            <rect x="4" y="5" width="16" height="15" rx="2" /><path d="M4 10h16M9 3v4M15 3v4" />
            @break
        @case('clock')
            <circle cx="12" cy="12" r="9" /><path d="M12 7v5l3 2" />
            @break
        @case('alert')
            <path d="M12 4 3 20h18L12 4ZM12 10v4M12 17h.01" />
            @break
        @case('inbox')
            <path d="M4 13.5 6.2 6a1.500 1.500 0 0 1 1.450-1h8.700a1.500 1.500 0 0 1 1.450 1L20 13.500V18a1.500 1.500 0 0 1-1.500 1.500h-13A1.500 1.500 0 0 1 4 18v-4.500ZM4 13.500h4.500l1.200 2.500h4.600l1.200-2.500H20" />
            @break
        @case('percent')
            <path d="M18 6 6 18" /><circle cx="7.500" cy="7.500" r="2.500" /><circle cx="16.500" cy="16.500" r="2.500" />
            @break
        @case('ban')
            <circle cx="12" cy="12" r="8.500" /><path d="M6 6l12 12" />
            @break
        @case('plus')
            <path d="M12 5v14M5 12h14" />
            @break
        @case('gate')
            <path d="M7 7h12M16 3l4 4-4 4M17 17H5M8 13l-4 4 4 4" />
            @break
        @case('tag')
            <path d="M3 12V4.5A1.5 1.5 0 0 1 4.5 3H12l9 9-8.5 8.5a1.5 1.5 0 0 1-2.1 0L3 12ZM8 8h.01" />
            @break
        @case('ticket')
            <rect x="3" y="5" width="18" height="14" rx="2" /><path d="M8 10h8M8 14h5" />
            @break
        @case('lock')
            <rect x="5" y="11" width="14" height="9" rx="2" /><path d="M8 11V8a4 4 0 0 1 8 0v3" />
            @break
        @case('users')
            <circle cx="9" cy="8" r="3" /><path d="M3.5 19a5.5 5.5 0 0 1 11 0M16 5.2a3 3 0 0 1 0 5.6M18.5 19a4.5 4.5 0 0 0-2.5-4" />
            @break
        @case('chart')
            <path d="M4 20V10M10 20V4M16 20v-7M22 20H2" />
            @break
        @case('bell')
            <path d="M6 9a6 6 0 1 1 12 0c0 4.5 1.5 6 2 7H4c.5-1 2-2.5 2-7ZM10 19a2 2 0 0 0 4 0" />
            @break
        @case('user')
            <circle cx="12" cy="8" r="3.5" /><path d="M5 20a7 7 0 0 1 14 0" />
            @break
        @case('logout')
            <path d="M9 4H6.5A1.5 1.5 0 0 0 5 5.5v13A1.5 1.5 0 0 0 6.5 20H9M15 8l4 4-4 4M19 12H9" />
            @break
        @case('chevron')
            <path d="m6 9 6 6 6-6" />
            @break
        @case('chat')
            <path d="M4 5.5A1.5 1.5 0 0 1 5.5 4h13A1.5 1.5 0 0 1 20 5.5v9a1.5 1.5 0 0 1-1.5 1.5H10l-4 4v-4H5.5A1.5 1.5 0 0 1 4 14.5v-9ZM8 9h8M8 12h5" />
            @break
    @endswitch
</svg>
