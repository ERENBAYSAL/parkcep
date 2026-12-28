{{-- Bütün sayfalarda kullanılan araba çizimi (mobil uygulamadaki CarPainter ile aynı). --}}
<svg width="0" height="0" class="absolute" aria-hidden="true">
    <defs>
        <linearGradient id="car-shade" x1="0" x2="1" y1="0" y2="0">
            <stop offset="0" stop-color="#000" stop-opacity=".3" /><stop offset=".16" stop-color="#000" stop-opacity="0" />
            <stop offset=".5" stop-color="#fff" stop-opacity=".38" /><stop offset=".84" stop-color="#000" stop-opacity="0" />
            <stop offset="1" stop-color="#000" stop-opacity=".3" />
        </linearGradient>
        <g id="car-side"><path d="M11 70 1 74q-2 6 2 8l8-2z" fill="var(--car)" /><path d="M11 70 1 74q-2 6 2 8l8-2z" fill="#000" opacity=".25" /><path d="M15 78l7 18v22h-8zM14 122h8v20l-6 14z" fill="#1a2129" /><path d="M15 26Q18 13 30 9q1 7-5 13-5 5-10 4z" fill="#dde6ee" /><path d="M13 178q2 11 15 14l1-5q-10-2-13-10z" fill="#d8281f" /></g>
        <path id="car-body" d="M30 5C38 1 58 1 66 5c14 4 20 15 21 33 1 20-1 36-1 58 0 26 2 50 1 72-1 18-7 26-21 28-10 2-26 2-36 0-14-2-20-10-21-28-1-22 1-46 1-72 0-22-2-38-1-58C10 20 16 9 30 5z" />
        <symbol id="car" viewBox="0 0 96 200" overflow="visible">
            <g fill="#0c0e11"><rect x="5" y="30" width="8" height="30" rx="3" /><rect x="83" y="30" width="8" height="30" rx="3" /><rect x="5" y="142" width="8" height="30" rx="3" /><rect x="83" y="142" width="8" height="30" rx="3" /></g>
            <use href="#car-body" fill="var(--car)" /><use href="#car-body" fill="url(#car-shade)" />
            <path d="M28 14q-3 22-6 42M68 14q3 22 6 42M20 176q28 8 56 0" fill="none" stroke="#000" stroke-opacity=".22" stroke-width="1.6" stroke-linecap="round" />
            <path d="M18 70q30-20 60 0l-8 22q-22-8-44 0zM26 146q22 6 44 0l6 18q-28 10-56 0z" fill="#1a2129" />
            <path d="M34 62l12-3-9 29-9 3z" fill="#fff" opacity=".16" />
            <use href="#car-side" /><use href="#car-side" transform="matrix(-1 0 0 1 96 0)" />
        </symbol>
    </defs>
</svg>
