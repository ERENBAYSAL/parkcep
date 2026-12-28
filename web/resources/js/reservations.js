import { api } from './api.js';
import { clock, dateTime, formatPlate, istDate } from './format.js';
import { compose, lotPicker, qs } from './lib.js';

const STATUS = {
    confirmed: { label: 'Onaylı', cls: 'badge-blue' },
    in_progress: { label: 'Araç içeride', cls: 'badge-green' },
    completed: { label: 'Tamamlandı', cls: 'badge-gray' },
    cancelled: { label: 'İptal edildi', cls: 'badge-red' },
    no_show: { label: 'Gelmedi', cls: 'badge-amber' },
};

const CONFLICT = {
    spot_reserved: 'Park yeri bu sürede başka bir rezervasyona ayrılmış.',
    spot_subscription: 'Park yeri bu sürede bir aboneye ayrılmış.',
    lot_closed: 'Otopark bu sürede geçici olarak kapalı.',
    outside_hours: "Uzatma, otoparkın çalışma saatleri dışına taşıyor.",
    vehicle_busy: 'Araç bu sürede başka bir rezervasyonda.',
};

/** Rezervasyon listesi; yetkili personel uzatır, işletme yöneticisi gerekçeyle iptal eder. */
export function reservationsPage(canCancel, canExtend) {
    return compose(lotPicker(), {
        canCancel,
        canExtend,
        statuses: Object.entries(STATUS).map(([key, value]) => ({ key, label: value.label })),

        filters: { status: '', from: '', to: '' },
        rows: [],
        meta: { current_page: 1, last_page: 1, total: 0 },
        loading: false,
        error: '',
        notice: '',

        cancelTarget: null,
        cancelReason: '',
        cancelBusy: false,
        cancelError: '',

        extendTarget: null,
        extendMinutes: 60,
        extendBusy: false,
        extendError: '',
        extendResult: null,
        extendConflict: null,

        init() {
            this.loadLots();
        },

        async onLotChange() {
            await this.load(1);
        },

        async load(page = 1) {
            this.loading = true;
            this.error = '';

            try {
                const res = await api(
                    'GET',
                    this.lotUrl('/reservations') +
                        qs({
                            page,
                            status: this.filters.status,
                            date_from: this.filters.from,
                            date_to: this.filters.to,
                        }),
                );

                this.rows = res.data;
                this.meta = res.meta;
            } catch (e) {
                this.error = (e.errors?.date_to || e.errors?.date_from || [])[0] || e.message;
            } finally {
                this.loading = false;
            }
        },

        // ---- hızlı tarih seçimi ----------------------------------------------------------------

        ranges: [
            { key: 'all', label: 'Tümü' },
            { key: 'today', label: 'Bugün', from: 0, to: 0 },
            { key: 'tomorrow', label: 'Yarın', from: 1, to: 1 },
            { key: 'week', label: 'Önümüzdeki 7 gün', from: 0, to: 6 },
        ],

        isRange(r) {
            return this.filters.from === (r.key === 'all' ? '' : istDate(r.from)) && this.filters.to === (r.key === 'all' ? '' : istDate(r.to));
        },

        setRange(r) {
            this.filters.from = r.key === 'all' ? '' : istDate(r.from);
            this.filters.to = r.key === 'all' ? '' : istDate(r.to);

            return this.load(1);
        },

        clearFilters() {
            this.filters = { status: '', from: '', to: '' };

            return this.load(1);
        },

        statusOf(status) {
            return STATUS[status] ?? { label: status, cls: 'badge-gray' };
        },

        range(r) {
            return `${dateTime(r.starts_at)} – ${clock(r.ends_at)}`;
        },

        plate(value) {
            return formatPlate(value);
        },

        canExtendRow(r) {
            return this.canExtend && ['confirmed', 'in_progress'].includes(r.status);
        },

        canCancelRow(r) {
            return this.canCancel && r.status === 'confirmed';
        },

        // ---- uzatma --------------------------------------------------------------------------

        isFixed() {
            return this.currentLot()?.reservation_settings?.mode === 'fixed';
        },

        extendOptions() {
            const settings = this.currentLot()?.reservation_settings;

            return settings?.mode === 'fixed' && settings.fixed_durations.length
                ? settings.fixed_durations
                : [15, 30, 60, 120];
        },

        openExtend(r) {
            this.extendTarget = r;
            this.extendMinutes = this.isFixed() ? this.extendOptions()[0] : 60;
            this.extendError = '';
            this.extendResult = null;
            this.extendConflict = null;
        },

        async submitExtend() {
            this.extendBusy = true;
            this.extendError = '';
            this.extendConflict = null;
            this.extendResult = null;

            try {
                const res = await api(
                    'POST',
                    this.lotUrl(`/reservations/${this.extendTarget.id}/extend`),
                    { extra_minutes: Number(this.extendMinutes) },
                );

                this.extendResult = res.extension;
                await this.load(this.meta.current_page);
            } catch (e) {
                if (e.status === 409 && e.data?.code === 'extension_conflict') {
                    this.extendConflict = {
                        reason: CONFLICT[e.data.reason] || 'Çakışma var.',
                        max: e.data.max_extra_minutes ?? 0,
                        reservations: e.data.details?.reservations || [],
                        closure: e.data.details?.closure || null,
                    };
                } else {
                    this.extendError = (e.errors?.extra_minutes || [])[0] || e.message;
                }
            } finally {
                this.extendBusy = false;
            }
        },

        when(iso) {
            return dateTime(iso);
        },

        time(iso) {
            return clock(iso);
        },

        // ---- iptal ---------------------------------------------------------------------------

        openCancel(r) {
            this.cancelTarget = r;
            this.cancelReason = '';
            this.cancelError = '';
        },

        async submitCancel() {
            if (!this.cancelReason.trim()) {
                this.cancelError = 'Gerekçe zorunludur.';

                return;
            }

            this.cancelBusy = true;
            this.cancelError = '';

            try {
                await api('POST', this.lotUrl(`/reservations/${this.cancelTarget.id}/cancel`), {
                    reason: this.cancelReason.trim(),
                });

                this.notice = 'Rezervasyon iptal edildi; müşteriye bildirim gönderildi.';
                this.cancelTarget = null;
                await this.load(this.meta.current_page);
            } catch (e) {
                this.cancelError = (e.errors?.reason || [])[0] || e.message;
            } finally {
                this.cancelBusy = false;
            }
        },
    });
}
