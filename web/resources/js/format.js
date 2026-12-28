export const TZ = 'Europe/Istanbul';

/** Türkiye gününe göre YYYY-MM-DD; offsetDays gün ileri/geri. */
export function istDate(offsetDays = 0) {
    const day = new Date(Date.now() + offsetDays * 86400000);

    return new Intl.DateTimeFormat('en-CA', { timeZone: TZ, year: 'numeric', month: '2-digit', day: '2-digit' }).format(day);
}

export function money(kurus) {
    // Sunucudaki Money::format ile aynı biçim: 1.234,50 TL
    const amount = (Number(kurus || 0) / 100).toLocaleString('tr-TR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    return `${amount} TL`;
}

export function clock(iso) {
    return iso ? new Date(iso).toLocaleTimeString('tr-TR', { hour: '2-digit', minute: '2-digit', timeZone: TZ }) : '';
}

export function dateTime(iso) {
    return iso ? new Date(iso).toLocaleString('tr-TR', { dateStyle: 'medium', timeStyle: 'short', timeZone: TZ }) : '';
}

/** Bilet koçanı: "29" ve "Ara". */
export function dayOf(iso) {
    return new Intl.DateTimeFormat('tr-TR', { timeZone: TZ, day: 'numeric' }).format(new Date(iso));
}

export function monthOf(iso) {
    return new Intl.DateTimeFormat('tr-TR', { timeZone: TZ, month: 'short' }).format(new Date(iso));
}

export function weekday(date) {
    return new Date(`${date}T12:00:00+03:00`).toLocaleDateString('tr-TR', { weekday: 'short', timeZone: TZ });
}

/** 34ABC123 -> 34 ABC 123 */
export function formatPlate(plate) {
    const match = /^(\d{2})([A-Z]+)(\d+)$/.exec(plate || '');

    return match ? `${match[1]} ${match[2]} ${match[3]}` : plate || '';
}

/** Saniye -> "2 sa 15 dk" / "45 dk". */
export function duration(seconds) {
    const minutes = Math.floor(Number(seconds || 0) / 60);
    const hours = Math.floor(minutes / 60);

    return hours > 0 ? `${hours} sa ${minutes % 60} dk` : `${minutes} dk`;
}

/** "5 dk önce" gibi göreli zaman; bir haftadan eskiyse tam tarih. */
export function ago(iso) {
    const seconds = Math.max(0, Math.floor((Date.now() - Date.parse(iso)) / 1000));

    if (seconds < 60) {
        return 'şimdi';
    }

    const minutes = Math.floor(seconds / 60);

    if (minutes < 60) {
        return `${minutes} dk önce`;
    }

    const hours = Math.floor(minutes / 60);

    if (hours < 24) {
        return `${hours} sa önce`;
    }

    const days = Math.floor(hours / 24);

    return days < 7 ? `${days} gün önce` : dateTime(iso);
}

/** <input type="datetime-local"> değeri -> ISO (UTC); boşsa boş metin. */
export function localToIso(value) {
    return value ? new Date(value).toISOString() : '';
}

const BUSINESS_STATUS = {
    active: { label: 'Aktif', cls: 'badge-green' },
    disabled: { label: 'Devre dışı', cls: 'badge-red' },
    pending: { label: 'Onay bekliyor', cls: 'badge-amber' },
    rejected: { label: 'Reddedildi', cls: 'badge-gray' },
};

/** İşletme durumunun etiketi ve rengi. */
export function businessStatus(status) {
    return BUSINESS_STATUS[status] ?? { label: status, cls: 'badge-gray' };
}
