/**
 * Türkiye plaka kuralı (Karayolları Trafik Yönetmeliği md. 55; sunucuda PlateNormalizer::PATTERN):
 * il kodu 01-81, sonra 1 harf + 4-5 rakam, 2 harf + 3-4 rakam veya 3 harf + 2-3 rakam. Q, W, X ve Türkçe harf yok.
 */
const DIGITS = { 1: [4, 5], 2: [3, 4], 3: [2, 3] };

export function normalizePlate(value) {
    return String(value ?? '')
        .replace(/[ıİi]/g, 'I')
        .toUpperCase()
        .replace(/[\s-]+/g, '');
}

const isCity = (text) => (text.length === 1 ? /[0-8]/ : /^(0[1-9]|[1-7]\d|8[01])$/).test(text);

/** Karakterleri sırayla yerine koyar; kurala uymayanı almaz ve nedenini söyler. */
export function readPlate(value) {
    let city = '';
    let letters = '';
    let digits = '';
    let problem = '';

    for (const char of normalizePlate(value)) {
        const isDigit = /\d/.test(char);

        if (city.length < 2) {
            if (isDigit && isCity(city + char)) city += char;
            else problem = 'Plaka il koduyla başlar: 01 ile 81 arası.';
        } else if (!isDigit) {
            if (!/[A-PR-VYZ]/.test(char)) problem = 'Plakada Ç, Ğ, Ö, Ş, Ü, Q, W, X harfleri kullanılmaz.';
            else if (digits) problem = 'Rakamlardan sonra harf gelmez.';
            else if (letters.length === 3) problem = 'En fazla 3 harf olabilir.';
            else letters += char;
        } else if (!letters) {
            problem = 'İl kodundan sonra harf gelir.';
        } else if (digits.length === DIGITS[letters.length][1]) {
            problem = `${letters.length} harfli plakada en fazla ${DIGITS[letters.length][1]} rakam olur.`;
        } else {
            digits += char;
        }
    }

    const complete = letters !== '' && digits.length >= DIGITS[letters.length][0];

    return { text: [city, letters, digits].filter(Boolean).join(' '), city, letters, digits, complete, problem };
}

/** Yazarken: "34abc1" -> "34 ABC 1". */
export function typingPlate(value) {
    return readPlate(value).text;
}

export function isPlate(value) {
    const plate = readPlate(value);

    return plate.complete && !plate.problem;
}

/** Sıradaki adım; plaka tamamsa boş. */
export function plateHint(value) {
    const { city, letters, complete, problem } = readPlate(value);

    if (problem || complete) return problem;
    if (city.length < 2) return city ? 'İl kodunun ikinci rakamını yazın.' : '';
    if (!letters) return 'Şimdi 1, 2 veya 3 harf yazın.';

    const [min, max] = DIGITS[letters.length];

    return `${letters.length} harften sonra ${min} veya ${max} rakam gelir.`;
}

/** x-plate: x-model ile birlikte; yazılanı plaka biçimine sokar, kural dışı karakteri almaz. */
export function registerPlate(Alpine) {
    Alpine.directive('plate', (el, _, { cleanup }) => {
        el.setAttribute('autocapitalize', 'characters');
        el.setAttribute('spellcheck', 'false');

        const onInput = () => {
            // Ortadan düzeltirken imleç kaymasın diye yalnızca sona yazarken biçimlenir.
            if (el.selectionStart === el.value.length) {
                el.value = typingPlate(el.value);
            }
        };

        const onBlur = () => {
            const text = typingPlate(el.value);

            if (el.value && text !== el.value) {
                el.value = text;
                el.dispatchEvent(new Event('input', { bubbles: true }));
            }
        };

        el.addEventListener('input', onInput, true);
        el.addEventListener('blur', onBlur);
        cleanup(() => {
            el.removeEventListener('input', onInput, true);
            el.removeEventListener('blur', onBlur);
        });
    });
}
