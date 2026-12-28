import { api } from './api.js';
import { clock, formatPlate, istDate, money, weekday } from './format.js';

const RESERVATION_STATUS = {
    confirmed: { label: 'Onaylı', cls: 'badge-blue' },
    in_progress: { label: 'Araç içeride', cls: 'badge-green' },
    completed: { label: 'Tamamlandı', cls: 'badge-gray' },
    cancelled: { label: 'İptal', cls: 'badge-red' },
    no_show: { label: 'Gelmedi', cls: 'badge-amber' },
};

/** İşletme yöneticisi / personel gösterge paneli. Veriyi, kullanıcının görebildiği rapor uçlarından alır. */
export function businessDashboard() {
    return {
        loading: true,
        error: '',
        allowed: [],

        occupancy: null,
        lots: [],
        entries: null,
        reservations: null,
        rows: [],
        revenue: null,
        week: [],
        expiring: null,

        async init() {
            try {
                // Tüm özetler tek istekte gelir; göremediğiniz raporların parçaları yanıtta yoktur.
                const res = await api('GET', '/api/v1/dashboard');

                this.allowed = res.allowed;

                if (res.occupancy) {
                    this.occupancy = res.occupancy.summary;
                    this.lots = res.occupancy.lots;
                }

                if (res.entries) {
                    this.entries = res.entries;
                }

                if (res.reservations) {
                    this.reservations = res.reservations.summary;
                    this.rows = res.reservations.rows;
                }

                if (res.revenue) {
                    this.week = res.revenue.week.map((day) => ({
                        date: day.date,
                        label: weekday(day.date),
                        total: day.total,
                    }));
                    this.revenue = this.week[this.week.length - 1].total;
                }

                if (res.expiring !== undefined) {
                    this.expiring = res.expiring;
                }
            } catch (e) {
                this.error = e.message;
            } finally {
                this.loading = false;
            }
        },

        can(key) {
            return this.allowed.includes(key);
        },

        get rate() {
            const o = this.occupancy;

            if (!o || !o.usable) {
                return null;
            }

            return Math.round(((o.occupied + o.reserved) / o.usable) * 100);
        },

        pct(key) {
            const o = this.occupancy;

            return o && o.total ? Math.round((o[key] / o.total) * 100) : 0;
        },

        lotPct(lot, key) {
            return lot.total ? Math.round((lot[key] / lot.total) * 100) : 0;
        },

        get weekMax() {
            return Math.max(1, ...this.week.map((day) => day.total));
        },

        barHeight(day) {
            return day.total > 0 ? Math.max(6, Math.round((day.total / this.weekMax) * 100)) : 2;
        },

        weekTotal() {
            return this.week.reduce((sum, day) => sum + day.total, 0);
        },

        money(value) {
            return money(value);
        },

        clock(iso) {
            return clock(iso);
        },

        plate(value) {
            return formatPlate(value);
        },

        statusOf(status) {
            return RESERVATION_STATUS[status] ?? { label: status, cls: 'badge-gray' };
        },
    };
}
