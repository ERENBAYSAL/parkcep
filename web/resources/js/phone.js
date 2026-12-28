const TEMPLATE = '0___ ___ __ __';
const GROUPS = [4, 7, 9];

/** "5321112233", "+90 532…", "0532…" -> "0532 111 22 33". 11 haneden fazlası alınmaz. */
export function formatPhone(value) {
    const text = String(value ?? '').trim();
    let digits = text.replace(/\D/g, '');

    if (digits.startsWith('90') && (text.startsWith('+') || digits.length > 11)) {
        digits = digits.slice(2);
    }

    if (digits && !digits.startsWith('0')) {
        digits = `0${digits}`;
    }

    digits = digits.slice(0, 11);

    return [digits.slice(0, GROUPS[0]), digits.slice(GROUPS[0], GROUPS[1]), digits.slice(GROUPS[1], GROUPS[2]), digits.slice(GROUPS[2])]
        .filter(Boolean)
        .join(' ');
}

export function isCompletePhone(value) {
    return /^0[2-58]\d{9}$/.test(formatPhone(value).replace(/\s/g, ''));
}

/**
 * x-phone: kutuda "0___ ___ __ __" şablonu görünür, yazılan rakamlar yerine oturur, fazlası girilemez.
 * x-model ile birlikte kullanılır.
 */
export function registerPhone(Alpine) {
    Alpine.directive('phone', (el, _, { evaluateLater, effect, cleanup }) => {
        const ghost = document.createElement('span');
        const wrap = document.createElement('span');

        ghost.className = 'phone-ghost';
        ghost.setAttribute('aria-hidden', 'true');
        wrap.className = 'phone-field';
        el.before(wrap);
        wrap.append(el, ghost);
        el.setAttribute('inputmode', 'tel');
        el.removeAttribute('maxlength');
        el.removeAttribute('placeholder');

        const paint = () => {
            const typed = document.createElement('i');

            typed.textContent = el.value;
            ghost.replaceChildren(typed, TEMPLATE.slice(el.value.length));
        };

        // Yakalama aşamasında çalışır: x-model değeri okumadan önce biçimlenmiş olur.
        const onInput = () => {
            const caret = el.selectionStart ?? el.value.length;
            const atEnd = caret === el.value.length;
            const before = el.value.slice(0, caret).replace(/\D/g, '').length;
            const hadZero = el.value.replace(/\D/g, '').startsWith('0');

            el.value = formatPhone(el.value);

            if (!atEnd) {
                let left = before + (hadZero ? 0 : 1);
                let position = 0;

                while (left > 0 && position < el.value.length) {
                    if (/\d/.test(el.value[position])) left -= 1;
                    position += 1;
                }

                el.setSelectionRange(position, position);
            }

            paint();
        };

        el.addEventListener('input', onInput, true);

        // Değer koddan değişince (sorgudan dolma, formu temizleme) şablon da yenilenir.
        const read = evaluateLater(el.getAttribute('x-model') ?? "''");

        effect(() =>
            read((value) =>
                queueMicrotask(() => {
                    el.value = formatPhone(value);
                    paint();
                }),
            ),
        );

        cleanup(() => el.removeEventListener('input', onInput, true));
    });
}
