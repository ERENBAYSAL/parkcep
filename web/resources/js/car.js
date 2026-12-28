// Aracın kayıtlı renk adından çizim rengi (mobil uygulamadaki carPaint ile aynı liste).
const PAINTS = [
    [/siyah/, '#2b3036'],
    [/beyaz/, '#f1f3f5'],
    [/füme|antrasit|koyu gri/, '#5a626b'],
    [/gümüş/, '#c9ced4'],
    [/gri/, '#9aa2ab'],
    [/lacivert/, '#22408f'],
    [/turkuaz/, '#1c9ea8'],
    [/mavi/, '#2f74e0'],
    [/bordo/, '#7e1c2c'],
    [/kırmızı/, '#d03128'],
    [/turuncu/, '#ee7a1e'],
    [/sarı/, '#f3be25'],
    [/yeşil/, '#2e7d4f'],
    [/kahve/, '#6b4a35'],
    [/bej|krem/, '#dccfb4'],
    [/mor/, '#6a4bb0'],
];

export function carPaint(name) {
    const value = String(name ?? '').toLocaleLowerCase('tr');

    return PAINTS.find(([pattern]) => pattern.test(value))?.[1] ?? '#aeb6bf';
}

// Rengi bilinmeyen park hâlindeki araçlar: sokakta en çok görülen renkler, sırayla.
const STREET = ['#eef0f2', '#8b939d', '#2b3036', '#c9ced4', '#5a626b', '#22408f', '#eef0f2', '#a02a24', '#8b939d'];

export function streetPaint(index) {
    return STREET[(index * 7 + 3) % STREET.length];
}

/** Bir otoparkın yerlerini durum listesine açar; şeritte en çok `limit` yer çizilir, oran korunur. */
export function bayStates(lot, limit = 32) {
    const keys = ['occupied', 'reserved', 'available', 'out_of_service'];
    const scale = Math.min(1, limit / Math.max(1, lot.total));

    return keys.flatMap((key) => Array(lot[key] > 0 ? Math.max(1, Math.round(lot[key] * scale)) : 0).fill(key));
}
