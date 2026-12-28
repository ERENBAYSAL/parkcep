import { api } from './api.js';
import { dateTime, formatPlate, localToIso } from './format.js';
import { compose, lotPicker, qs } from './lib.js';

const PERIODS = [
    { key: 'day', label: 'Günlük', price: 'subscription_daily' },
    { key: 'week', label: 'Haftalık', price: 'subscription_weekly' },
    { key: 'month', label: 'Aylık', price: 'subscription_monthly' },
];

const STATUS = {
    active: { label: 'Aktif', cls: 'badge-green' },
    upcoming: { label: 'Başlamadı', cls: 'badge-blue' },
    expired: { label: 'Sona erdi', cls: 'badge-gray' },
    cancelled: { label: 'İptal edildi', cls: 'badge-red' },
};

const MODEL = {
    general: 'Genel kullanım',
    fixed_spot: 'Sabit yer',
};

const blank = () => ({
    customer_email: '',
    plate: '',
    period: 'month',
    payment_method: 'cash',
    starts_at: '',
    spot_id: '',
});

/** Abonelik listesi, satışı ve iptali (işletme yöneticisi). */
export function subscriptionsPage() {
    return compose(lotPicker(), {
        periods: PERIODS,
        statuses: [
            { key: 'active', label: 'Aktif' },
            { key: 'expiring_soon', label: 'Yakında bitecek' },
            { key: 'upcoming', label: 'Başlamamış' },
            { key: 'expired', label: 'Sona ermiş' },
            { key: 'cancelled', label: 'İptal edilmiş' },
        ],

        filters: { status: '', plate: '' },
        rows: [],
        meta: { current_page: 1, last_page: 1, total: 0 },
        loading: false,
        error: '',
        notice: '',

        tariff: null,
        spots: [],

        createOpen: false,
        form: blank(),
        errors: {},
        formError: '',
        saving: false,

        cancelTarget: null,
        cancelReason: '',
        cancelBusy: false,
        cancelError: '',

        init() {
            this.loadLots();
        },

        async onLotChange() {
            this.notice = '';

            await Promise.all([this.load(1), this.loadTariff(), this.loadSpots()]);
        },

        model() {
            return this.currentLot()?.subscription_model ?? null;
        },

        modelText() {
            return MODEL[this.model()] ?? 'Abonelik satılmıyor';
        },

        async load(page = 1) {
            this.loading = true;
            this.error = '';

            try {
                const plate = this.filters.plate.toUpperCase().replace(/[\s-]+/g, '');
                const res = await api(
                    'GET',
                    this.lotUrl('/subscriptions') + qs({ page, status: this.filters.status, plate }),
                );

                this.rows = res.data;
                this.meta = res.meta;
            } catch (e) {
                this.error = (e.errors?.plate || e.errors?.status || [])[0] || e.message;
            } finally {
                this.loading = false;
            }
        },

        async loadTariff() {
            try {
                const res = await api('GET', this.lotUrl('/tariffs/current'));

                this.tariff = res.data;
            } catch (_) {
                this.tariff = null;
            }
        },

        async loadSpots() {
            this.spots = [];

            if (this.model() !== 'fixed_spot') {
                return;
            }

            try {
                const res = await api('GET', this.lotUrl('/spots'));

                this.spots = res.data.filter((spot) => spot.status !== 'out_of_service');
            } catch (_) {
                this.spots = [];
            }
        },

        statusOf(row) {
            if (row.status === 'active' && row.expiring_soon) {
                return { label: 'Yakında bitecek', cls: 'badge-amber' };
            }

            return STATUS[row.status] ?? { label: row.status, cls: 'badge-gray' };
        },

        periodLabel(key) {
            return PERIODS.find((p) => p.key === key)?.label ?? key;
        },

        methodLabel(key) {
            return key === 'card' ? 'Kart' : 'Nakit';
        },

        plate(value) {
            return formatPlate(value);
        },

        when(iso) {
            return dateTime(iso);
        },

        priceHint() {
            if (!this.tariff) {
                return { ok: false, text: 'Bu otopark için tarife tanımlı değil; abonelik satılamaz.' };
            }

            const period = PERIODS.find((p) => p.key === this.form.period);
            const price = this.tariff.display[period.price];

            return price
                ? { ok: true, text: `Dönem ücreti: ${price}` }
                : { ok: false, text: 'Tarifede bu dönem için abonelik fiyatı tanımlı değil.' };
        },

        err(field) {
            return (this.errors[field] || [])[0] || '';
        },

        openCreate() {
            this.form = blank();
            this.errors = {};
            this.formError = '';
            this.createOpen = true;
            this.$nextTick(() => this.$refs.email?.focus());
        },

        async create() {
            this.errors = {};
            this.formError = '';

            const f = this.form;
            const payload = {
                customer_email: f.customer_email.trim(),
                plate: f.plate.toUpperCase().replace(/[\s-]+/g, ''),
                period: f.period,
                payment_method: f.payment_method,
            };

            if (f.starts_at) {
                payload.starts_at = localToIso(f.starts_at);
            }

            if (this.model() === 'fixed_spot') {
                if (!f.spot_id) {
                    this.errors = { spot_id: ['Bir park yeri seçin.'] };

                    return;
                }

                payload.spot_id = Number(f.spot_id);
            }

            this.saving = true;

            try {
                await api('POST', this.lotUrl('/subscriptions'), payload);

                this.createOpen = false;
                this.notice = `${this.plate(payload.plate)} için abonelik oluşturuldu.`;

                await this.load(1);
            } catch (e) {
                this.errors = e.errors || {};
                this.formError = Object.keys(this.errors).length ? '' : e.message;
            } finally {
                this.saving = false;
            }
        },

        openCancel(row) {
            this.cancelTarget = row;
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
                await api('POST', this.lotUrl(`/subscriptions/${this.cancelTarget.id}/cancel`), {
                    reason: this.cancelReason.trim(),
                });

                this.notice = 'Abonelik iptal edildi. İade bu sürümde kaydedilmez.';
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
