import { api } from './api.js';
import { dateTime, money } from './format.js';
import { compose, lotPicker, qs, toKurus } from './lib.js';

const blank = () => ({
    model: 'hourly',
    rate: '',
    free: '0',
    cap: '',
    subDaily: '',
    subWeekly: '',
    subMonthly: '',
    effective: '',
});

const FIELD_MAP = {
    pricing_model: 'model',
    hourly_rate_kurus: 'rate',
    daily_rate_kurus: 'rate',
    free_minutes: 'free',
    daily_cap_kurus: 'cap',
    'subscription_prices.daily_kurus': 'subDaily',
    'subscription_prices.weekly_kurus': 'subWeekly',
    'subscription_prices.monthly_kurus': 'subMonthly',
    effective_from: 'effective',
};

const BAD_AMOUNT = 'Geçerli bir tutar girin (örn. 60,00).';

/** Tarifeler: geçerli tarife, ücret önizleme, sürüm geçmişi ve yeni sürüm ekleme. */
export function tariffsPage(canManage) {
    return compose(lotPicker(), {
        canManage,
        loading: false,
        error: '',
        tariffs: [],
        currentId: null,
        cur: null,

        createOpen: false,
        form: blank(),
        errors: {},
        formError: '',
        saving: false,

        previewMinutes: 75,
        preview: null,
        previewError: '',
        previewBusy: false,

        init() {
            this.loadLots();
        },

        async onLotChange() {
            this.preview = null;
            this.previewError = '';

            await this.load();
        },

        async load() {
            this.loading = true;
            this.error = '';

            try {
                const res = await api('GET', this.lotUrl('/tariffs'));

                this.tariffs = res.data;
                this.currentId = res.current_tariff_id ?? null;
                this.cur = this.tariffs.find((t) => t.id === this.currentId) || null;
            } catch (e) {
                this.error = e.message;
            } finally {
                this.loading = false;
            }
        },

        status(t) {
            if (t.id === this.currentId) {
                return { label: 'Geçerli', cls: 'badge-green' };
            }

            if (new Date(t.effective_from).getTime() > Date.now()) {
                return { label: 'Planlandı', cls: 'badge-blue' };
            }

            return { label: 'Eski sürüm', cls: 'badge-gray' };
        },

        modelLabel(t) {
            return t.pricing_model === 'daily' ? 'Günlük' : 'Saatlik';
        },

        rate(t) {
            return t.pricing_model === 'daily' ? `${t.display.daily_rate} / gün` : `${t.display.hourly_rate} / saat`;
        },

        subscriptions(t) {
            const d = t.display;

            const prices = [d.subscription_daily, d.subscription_weekly, d.subscription_monthly];

            return prices.some(Boolean) ? prices.map((v) => v ?? '—').join(' · ') : 'Tanımlı değil';
        },

        when(iso) {
            return dateTime(iso);
        },

        money(kurus) {
            return money(kurus);
        },

        err(field) {
            return (this.errors[field] || [])[0] || '';
        },

        openCreate() {
            this.form = blank();
            this.errors = {};
            this.formError = '';
            this.createOpen = true;
            this.$nextTick(() => this.$refs.rate?.focus());
        },

        async create() {
            this.errors = {};
            this.formError = '';

            const f = this.form;
            const rate = toKurus(f.rate);

            if (rate === null || Number.isNaN(rate)) {
                this.errors = { rate: [BAD_AMOUNT] };

                return;
            }

            const payload = { pricing_model: f.model, free_minutes: Number(f.free || 0) };

            if (f.model === 'hourly') {
                payload.hourly_rate_kurus = rate;

                if (String(f.cap).trim() !== '') {
                    const cap = toKurus(f.cap);

                    if (cap === null || Number.isNaN(cap)) {
                        this.errors = { cap: [BAD_AMOUNT] };

                        return;
                    }

                    payload.daily_cap_kurus = cap;
                }
            } else {
                payload.daily_rate_kurus = rate;
            }

            const subscriptions = {};

            for (const [key, field] of [
                ['daily_kurus', 'subDaily'],
                ['weekly_kurus', 'subWeekly'],
                ['monthly_kurus', 'subMonthly'],
            ]) {
                if (String(f[field]).trim() === '') {
                    continue;
                }

                const value = toKurus(f[field]);

                if (value === null || Number.isNaN(value)) {
                    this.errors = { [field]: [BAD_AMOUNT] };

                    return;
                }

                subscriptions[key] = value;
            }

            if (Object.keys(subscriptions).length) {
                payload.subscription_prices = subscriptions;
            }

            if (f.effective) {
                payload.effective_from = new Date(f.effective).toISOString();
            }

            this.saving = true;

            try {
                await api('POST', this.lotUrl('/tariffs'), payload);

                this.createOpen = false;
                await this.load();
            } catch (e) {
                const mapped = {};

                for (const [key, messages] of Object.entries(e.errors || {})) {
                    mapped[FIELD_MAP[key] || key] = messages;
                }

                this.errors = mapped;
                this.formError = Object.keys(mapped).length ? '' : e.message;
            } finally {
                this.saving = false;
            }
        },

        async runPreview() {
            this.previewError = '';
            this.preview = null;

            const minutes = Number(this.previewMinutes);

            if (!Number.isInteger(minutes) || minutes < 1) {
                this.previewError = 'Geçerli bir süre (dakika) girin.';

                return;
            }

            this.previewBusy = true;

            try {
                this.preview = await api('GET', this.lotUrl('/fee-preview') + qs({ duration_minutes: minutes }));
            } catch (e) {
                this.previewError = (e.errors?.duration_minutes || [])[0] || e.message;
            } finally {
                this.previewBusy = false;
            }
        },
    });
}
