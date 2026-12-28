import { api } from './api.js';

/** Alpine bileşenlerini birleştirir; getter'ları kopyalamak yerine tanımlarıyla taşır. */
export function compose(...parts) {
    const target = {};

    for (const part of parts) {
        Object.defineProperties(target, Object.getOwnPropertyDescriptors(part));
    }

    return target;
}

/** { a: 1, b: '' } -> "?a=1" (boş değerler atlanır). */
export function qs(params) {
    const search = new URLSearchParams();

    Object.entries(params).forEach(([key, value]) => {
        if (value !== '' && value !== null && value !== undefined) {
            search.set(key, value);
        }
    });

    const text = search.toString();

    return text ? `?${text}` : '';
}

/**
 * "60", "60,50", "1.234,50", "60.5" -> kuruş (tam sayı). Boş girdi null, geçersiz girdi NaN döner.
 * Para hesabında kayan noktalı sayı kullanılmaz.
 */
export function toKurus(input) {
    let text = String(input ?? '').trim().replace(/\s/g, '');

    if (text === '') {
        return null;
    }

    if (text.includes(',')) {
        text = text.replace(/\./g, '').replace(',', '.');
    } else if (!/^\d+\.\d{1,2}$/.test(text)) {
        text = text.replace(/\./g, '');
    }

    if (!/^\d+(\.\d{1,2})?$/.test(text)) {
        return NaN;
    }

    const [whole, fraction = ''] = text.split('.');

    return Number(whole) * 100 + Number((fraction + '00').slice(0, 2));
}

/**
 * Otopark seçici: kullanıcının görebildiği otoparkları yükler, son seçimi hatırlar.
 * Sayfa kendi `onLotChange()` yöntemini tanımlar; seçim değişince çağrılır.
 */
export function lotPicker() {
    return {
        lots: [],
        lotId: null,
        lotsLoading: true,
        lotsError: '',

        async loadLots() {
            this.lotsLoading = true;
            this.lotsError = '';

            try {
                const res = await api('GET', '/api/v1/parking-lots');

                this.lots = res.data;

                let saved = 0;

                try {
                    saved = Number(localStorage.getItem('park.lot'));
                } catch (_) {
                    saved = 0;
                }

                this.lotId = this.lots.some((lot) => lot.id === saved) ? saved : (this.lots[0]?.id ?? null);
            } catch (e) {
                this.lotsError = e.message;
            } finally {
                this.lotsLoading = false;
            }

            if (this.lotId !== null && typeof this.onLotChange === 'function') {
                await this.onLotChange();
            }
        },

        currentLot() {
            return this.lots.find((lot) => lot.id === this.lotId) || null;
        },

        async selectLot(id) {
            this.lotId = id;

            try {
                localStorage.setItem('park.lot', String(id));
            } catch (_) {
                // depolama kapalıysa seçim yalnızca bu sayfa için geçerli olur
            }

            if (typeof this.onLotChange === 'function') {
                await this.onLotChange();
            }
        },

        lotUrl(path = '') {
            return `/api/v1/parking-lots/${this.lotId}${path}`;
        },
    };
}
