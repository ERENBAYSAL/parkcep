import { api } from './api.js';
import { dateTime, duration, formatPlate, istDate, money } from './format.js';
import { qs } from './lib.js';
import { nextDirection, sortRows } from './sort.js';

const STATUS_LABELS = {
    revenue: { paid: 'Ödendi', pending: 'Beklemede', cancelled: 'İptal edildi' },
    'entries-exits': { active: 'İçeride', completed: 'Tamamlandı' },
    subscriptions: {
        active: 'Aktif',
        expiring_soon: 'Yakında bitecek',
        upcoming: 'Başlamamış',
        expired: 'Sona ermiş',
        cancelled: 'İptal edilmiş',
    },
    reservations: {
        confirmed: 'Onaylı',
        in_progress: 'Araç içeride',
        completed: 'Tamamlandı',
        cancelled: 'İptal edildi',
        no_show: 'Gelmedi',
    },
};

const TITLES = {
    occupancy: 'Doluluk',
    revenue: 'Gelir ve ödemeler',
    'entries-exits': 'Araç giriş-çıkış',
    subscriptions: 'Abonelikler',
    'staff-activity': 'Personel faaliyetleri',
    reservations: 'Rezervasyonlar',
};

function firstError(e) {
    const first = Object.values(e.errors || {})[0];

    return (first && first[0]) || e.message;
}

/** Altı rapor: filtreler, özet, tablo ve CSV/PDF indirme. Yetki ve otopark sınırları sunucuda uygulanır. */
export function reportsPage() {
    return {
        loadingIndex: true,
        error: '',
        available: [],
        lots: [],
        key: '',
        filters: { lot: '', from: istDate(-29), to: istDate(0), status: '' },
        result: null,
        sortKey: null,
        sortDir: 'asc',

        sortBy(column) {
            this.sortDir = nextDirection(this.sortKey, this.sortDir, column.key);
            this.sortKey = column.key;
        },

        /** Tablodaki (bu sayfadaki) satırlar, seçili sütuna göre sıralı. */
        sortedRows() {
            const column = (this.result?.columns ?? []).find((c) => c.key === this.sortKey);

            return sortRows(this.result?.data ?? [], column, this.sortDir);
        },

        loading: false,
        exportBusy: '',
        exportError: '',

        async init() {
            try {
                const [index, lots] = await Promise.all([api('GET', '/api/v1/reports'), api('GET', '/api/v1/parking-lots')]);

                this.available = index.data;
                this.lots = lots.data;
            } catch (e) {
                this.error = e.message;
                this.loadingIndex = false;

                return;
            }

            this.loadingIndex = false;

            let saved = '';

            try {
                saved = localStorage.getItem('park.report') || '';
            } catch (_) {
                saved = '';
            }

            const first = this.available.find((r) => r.key === saved) || this.available[0];

            if (first) {
                await this.select(first.key);
            }
        },

        title(key) {
            return TITLES[key] ?? key;
        },

        current() {
            return this.available.find((r) => r.key === this.key) || null;
        },

        statusOptions() {
            const labels = STATUS_LABELS[this.key] || {};

            return (this.current()?.statuses || []).map((key) => ({ key, label: labels[key] ?? key }));
        },

        async select(key) {
            this.key = key;
            this.filters.status = '';

            try {
                localStorage.setItem('park.report', key);
            } catch (_) {
                // depolama kapalıysa seçim yalnızca bu sayfa için geçerli olur
            }

            await this.load(1);
        },

        params(extra = {}) {
            const uses = this.current()?.uses_dates;

            return {
                parking_lot_id: this.filters.lot,
                date_from: uses ? this.filters.from : '',
                date_to: uses ? this.filters.to : '',
                status: this.filters.status,
                ...extra,
            };
        },

        async load(page = 1) {
            if (!this.key) {
                return;
            }

            this.loading = true;
            this.error = '';
            this.exportError = '';

            try {
                this.result = await api('GET', `/api/v1/reports/${this.key}` + qs(this.params({ page, per_page: 50 })));
            } catch (e) {
                this.result = null;
                this.error = firstError(e);
            } finally {
                this.loading = false;
            }
        },

        cell(col, row) {
            const value = row[col.key];

            if (value === null || value === undefined) {
                return '';
            }

            switch (col.type) {
                case 'money':
                    return money(value);
                case 'int':
                    return Number(value).toLocaleString('tr-TR');
                case 'duration':
                    return duration(value);
                case 'datetime':
                    return dateTime(value);
                case 'bool':
                    return value ? 'Evet' : 'Hayır';
                case 'plate':
                    return formatPlate(value);
                case 'enum':
                    return (col.labels && col.labels[value]) ?? value;
                default:
                    return String(value);
            }
        },

        summaryValue(field) {
            const value = this.result?.summary?.[field.key];

            if (value === null || value === undefined) {
                return '—';
            }

            switch (field.type) {
                case 'money':
                    return money(value);
                case 'duration':
                    return duration(value);
                default:
                    return Number(value).toLocaleString('tr-TR');
            }
        },

        rightAligned(col) {
            return ['int', 'money', 'duration'].includes(col.type);
        },

        async download(format) {
            this.exportBusy = format;
            this.exportError = '';

            try {
                const response = await fetch(`/api/v1/reports/${this.key}/export` + qs(this.params({ format })), {
                    credentials: 'same-origin',
                    headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: '*/*' },
                });

                const type = response.headers.get('content-type') || '';

                if (!response.ok || type.includes('application/json')) {
                    let message = 'Rapor indirilemedi.';

                    try {
                        const data = await response.json();

                        message = data.message || firstError({ errors: data.errors, message }) || message;
                    } catch (_) {
                        // gövde okunamadı
                    }

                    throw new Error(message);
                }

                const blob = await response.blob();
                const disposition = response.headers.get('content-disposition') || '';
                const match = /filename\*?=(?:UTF-8'')?"?([^";]+)"?/i.exec(disposition);
                const name = match ? decodeURIComponent(match[1]) : `rapor.${format}`;

                const url = URL.createObjectURL(blob);
                const link = document.createElement('a');

                link.href = url;
                link.download = name;
                document.body.appendChild(link);
                link.click();
                link.remove();
                URL.revokeObjectURL(url);
            } catch (e) {
                this.exportError = e.message;
            } finally {
                this.exportBusy = '';
            }
        },
    };
}
