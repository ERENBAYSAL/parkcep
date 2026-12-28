import { api } from './api.js';
import { plateHint } from './plate.js';
import { toast } from './ui.js';
import { brandOptions, colorOptions, modelOptions } from './vehicle-catalog.js';
import { carPaint } from './car.js';
import { clock, dateTime, dayOf, duration, formatPlate, monthOf } from './format.js';

const RESERVATION_STATUS = {
    confirmed: { label: 'Onaylı', cls: 'badge-blue' },
    in_progress: { label: 'Araç içeride', cls: 'badge-green' },
    completed: { label: 'Tamamlandı', cls: 'badge-gray' },
    cancelled: { label: 'İptal', cls: 'badge-red' },
    no_show: { label: 'Gelmedi', cls: 'badge-amber' },
};

const SUBSCRIPTION_STATUS = {
    active: { label: 'Aktif', cls: 'badge-green' },
    upcoming: { label: 'Başlamadı', cls: 'badge-blue' },
    expired: { label: 'Süresi doldu', cls: 'badge-gray' },
    cancelled: { label: 'İptal edildi', cls: 'badge-red' },
};

const PERIOD = { day: 'Günlük', week: 'Haftalık', month: 'Aylık' };
const METHOD = { cash: 'Nakit', card: 'Kart' };

/** Firmanın kendi yaptığı işletme hesabı başvurusu. */
export function registerForm() {
    return {
        form: {
            name: '',
            company_type: '',
            tax_office: '',
            tax_number: '',
            phone: '',
            email: '',
            city: '',
            district: '',
            address: '',
            password: '',
            password_confirmation: '',
        },
        errors: {},
        error: '',
        loading: false,
        done: false,

        err(field) {
            return (this.errors[field] || [])[0] || '';
        },

        async submit() {
            this.loading = true;
            this.errors = {};
            this.error = '';

            try {
                await api('POST', '/api/v1/auth/register-business', this.form);

                this.done = true;
                window.scrollTo({ top: 0 });
                toast('Başvurunuz iletildi', 'İnceleme tamamlanınca sonucu e-posta ile bildireceğiz.');
            } catch (e) {
                this.errors = e.errors || {};
                this.error = Object.keys(this.errors).length ? 'Lütfen işaretli alanları düzeltin.' : e.message;
                this.$nextTick(() => document.querySelector('.input-error')?.focus());
            } finally {
                this.loading = false;
            }
        },
    };
}

/** E-postası doğrulanmamış müşteriye uyarı ve doğrulama bağlantısını yeniden gönderme. */
export function verifyBanner() {
    return {
        busy: false,
        sent: false,
        error: '',

        async resend() {
            this.busy = true;
            this.error = '';

            try {
                await api('POST', '/api/v1/auth/email/resend');

                this.sent = true;
            } catch (e) {
                this.error = e.message;
            } finally {
                this.busy = false;
            }
        },
    };
}

/** Müşteri gösterge paneli. */
export function customerDashboard() {
    return {
        loading: true,
        error: '',
        vehicles: [],
        upcoming: [],
        inside: [],
        subscriptions: [],
        subscriptionTotal: 0,

        async init() {
            try {
                const [vehicles, confirmed, inside, subscriptions] = await Promise.all([
                    api('GET', '/api/v1/vehicles'),
                    api('GET', '/api/v1/reservations?status=confirmed'),
                    api('GET', '/api/v1/reservations?status=in_progress'),
                    api('GET', '/api/v1/subscriptions?status=active'),
                ]);

                const now = Date.now();

                this.vehicles = vehicles.data;
                this.upcoming = confirmed.data
                    .filter((r) => new Date(r.ends_at).getTime() > now)
                    .sort((a, b) => new Date(a.starts_at) - new Date(b.starts_at));
                this.inside = inside.data;
                this.subscriptions = subscriptions.data;
                this.subscriptionTotal = subscriptions.meta?.total ?? subscriptions.data.length;
            } catch (e) {
                this.error = e.message;
            } finally {
                this.loading = false;
            }
        },

        /** Panelde gösterilen park: içerideki araç, yoksa en yakın rezervasyon. */
        get current() {
            return this.inside[0] ?? this.upcoming[0] ?? null;
        },

        timeLeft(reservation) {
            const until = reservation.status === 'in_progress' ? reservation.ends_at : reservation.starts_at;
            const seconds = (new Date(until).getTime() - Date.now()) / 1000;

            if (reservation.status === 'in_progress') {
                return seconds > 0 ? `${duration(seconds)} kaldı` : 'Süre doldu';
            }

            if (seconds <= 0) {
                return 'Girişiniz bekleniyor';
            }

            return seconds < 86400 ? `${duration(seconds)} sonra` : dateTime(until);
        },

        paint: carPaint,
        day: dayOf,
        month: monthOf,

        statusOf(status) {
            return RESERVATION_STATUS[status] ?? { label: status, cls: 'badge-gray' };
        },

        when(iso) {
            return dateTime(iso);
        },

        clock(iso) {
            return clock(iso);
        },

        plate(value) {
            return formatPlate(value);
        },

        periodLabel(period) {
            return PERIOD[period] ?? period;
        },

        vehicleLine(vehicle) {
            return [vehicle.brand, vehicle.model, vehicle.color].filter(Boolean).join(' · ');
        },
    };
}

/** Araçlarım: ekle, düzenle, sil. */
export function customerVehicles() {
    return {
        brandOptions,
        modelOptions,
        colorOptions,
        paint: carPaint,
        plateHint,

        vehicles: [],
        loading: true,
        error: '',
        notice: '',

        form: { id: null, plate: '', brand: '', model: '', color: '' },
        formOpen: false,
        errors: {},
        formError: '',
        busy: false,

        removeTarget: null,
        removeBusy: false,
        removeError: '',

        async init() {
            await this.load();
        },

        async load() {
            this.loading = true;
            this.error = '';

            try {
                this.vehicles = (await api('GET', '/api/v1/vehicles')).data;
            } catch (e) {
                this.error = e.message;
            } finally {
                this.loading = false;
            }
        },

        err(field) {
            return (this.errors[field] || [])[0] || '';
        },

        plate(value) {
            return formatPlate(value);
        },

        line(vehicle) {
            return [vehicle.brand, vehicle.model, vehicle.color].filter(Boolean).join(' · ');
        },

        openForm(vehicle = null) {
            this.form = vehicle
                ? { id: vehicle.id, plate: vehicle.plate, brand: vehicle.brand ?? '', model: vehicle.model ?? '', color: vehicle.color ?? '' }
                : { id: null, plate: '', brand: '', model: '', color: '' };
            this.errors = {};
            this.formError = '';
            this.formOpen = true;
        },

        async save() {
            this.busy = true;
            this.errors = {};
            this.formError = '';

            const body = {
                brand: this.form.brand.trim() || null,
                model: this.form.model.trim() || null,
                color: this.form.color.trim() || null,
            };

            try {
                if (this.form.id) {
                    await api('PATCH', `/api/v1/vehicles/${this.form.id}`, body);
                    this.notice = 'Araç bilgileri güncellendi.';
                } else {
                    await api('POST', '/api/v1/vehicles', { plate: this.form.plate.trim(), ...body });
                    this.notice = 'Araç eklendi.';
                }

                this.formOpen = false;

                await this.load();
            } catch (e) {
                this.errors = e.errors || {};
                this.formError = Object.keys(this.errors).length ? '' : e.message;
            } finally {
                this.busy = false;
            }
        },

        askRemove(vehicle) {
            this.removeTarget = vehicle;
            this.removeError = '';
        },

        async remove() {
            this.removeBusy = true;
            this.removeError = '';

            try {
                await api('DELETE', `/api/v1/vehicles/${this.removeTarget.id}`);

                this.notice = 'Araç silindi.';
                this.removeTarget = null;

                await this.load();
            } catch (e) {
                this.removeError = e.message;
            } finally {
                this.removeBusy = false;
            }
        },
    };
}

/** Aboneliklerim (salt okunur). */
export function customerSubscriptions() {
    return {
        rows: [],
        loading: true,
        error: '',
        status: '',
        tabs: [
            ['', 'Tümü'],
            ['active', 'Aktif'],
            ['upcoming', 'Başlamayan'],
            ['expired', 'Süresi dolan'],
            ['cancelled', 'İptal'],
        ],

        async init() {
            await this.load();
        },

        async load() {
            this.loading = true;
            this.error = '';

            try {
                const query = this.status ? `?status=${this.status}` : '';

                this.rows = (await api('GET', `/api/v1/subscriptions${query}`)).data;
            } catch (e) {
                this.error = e.message;
            } finally {
                this.loading = false;
            }
        },

        async setStatus(status) {
            this.status = status;

            await this.load();
        },

        statusOf(row) {
            return SUBSCRIPTION_STATUS[row.status] ?? { label: row.status, cls: 'badge-gray' };
        },

        periodLabel(period) {
            return PERIOD[period] ?? period;
        },

        methodLabel(method) {
            return METHOD[method] ?? method;
        },

        when(iso) {
            return dateTime(iso);
        },

        plate(value) {
            return formatPlate(value);
        },
    };
}
