export { isPlate, normalizePlate } from './plate.js';

/** Girişi şu an yapılabilecek rezervasyon: giriş penceresi açık olan ilk onaylı kayıt. */
export function readyReservation(reservations, now = Date.now()) {
    return (
        (reservations ?? []).find(
            (r) =>
                r.status === 'confirmed' &&
                r.entry_from &&
                Date.parse(r.entry_from) <= now &&
                (!r.entry_until || now <= Date.parse(r.entry_until)),
        ) ?? null
    );
}

/**
 * Plaka sorgusuna göre girişin türü. Personel tür seçmez; kural sunucudaki sırayla aynıdır.
 * disowned: plakadaki rezervasyon gelen kişiye ait değil, araç rezervasyonsuz alınır.
 * inside | blocked (istenmeyen plaka) | reservation | fixed (sabit yer abonesi) | general (genel kullanım abonesi) | walkin | refused
 */
export function entryKind(lookup, allowWalkIns = true, now = Date.now(), disowned = false) {
    if (!lookup) return null;
    if (lookup.inside) return 'inside';
    if (lookup.blocked) return 'blocked';
    if (!disowned && readyReservation(lookup.reservations, now)) return 'reservation';
    if (lookup.subscription) return lookup.subscription.parking_spot ? 'fixed' : 'general';

    return allowWalkIns ? 'walkin' : 'refused';
}
