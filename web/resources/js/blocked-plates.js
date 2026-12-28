import { api } from './api.js';
import { dateTime } from './format.js';
import { qs } from './lib.js';

/** Eklenen plakanın süren işlemleri: hiçbiri kendiliğinden iptal edilmez, yönetici bilgilendirilir. */
export function openWarning(open) {
    const parts = [];

    if (open?.inside) parts.push('Araç şu an içeride, çıkışı normal yapılır.');
    if (open?.reservations) parts.push(`${open.reservations} ileri tarihli rezervasyonu var, kapıda alınmaz. Gerekiyorsa Rezervasyonlar ekranından iptal edin.`);
    if (open?.subscriptions) parts.push('Süren aboneliği var, kapıda alınmaz. Gerekiyorsa Abonelikler ekranından iptal edin.');

    return parts.join(' ');
}

const blank = () => ({ plate: '', reason: '' });

/** İstenmeyen plakalar (işletme yöneticisi). */
export function blockedPlatesPage() {
    return {
        rows: [],
        meta: null,
        q: '',
        loading: true,
        error: '',
        notice: '',
        warning: '',

        formOpen: false,
        form: blank(),
        errors: {},
        formError: '',
        saving: false,
        reasons: ['Ödeme yapmadan ayrıldı', 'Personele kötü davrandı', 'Başka araca zarar verdi', 'Park kurallarına uymadı'],

        removeTarget: null,
        busy: false,
        actionError: '',

        when: dateTime,

        init() {
            return this.load();
        },

        async load(page = 1) {
            this.loading = true;
            this.error = '';

            try {
                const res = await api('GET', '/api/v1/blocked-plates' + qs({ q: this.q, page }));

                this.rows = res.data;
                this.meta = res.meta;
            } catch (e) {
                this.error = e.message;
            } finally {
                this.loading = false;
            }
        },

        openCreate() {
            this.form = blank();
            this.errors = {};
            this.formError = '';
            this.formOpen = true;
        },

        err(field) {
            return (this.errors[field] || [])[0] || '';
        },

        async save() {
            this.saving = true;
            this.errors = {};
            this.formError = '';

            try {
                const res = await api('POST', '/api/v1/blocked-plates', this.form);

                this.formOpen = false;
                this.notice = `${res.data.plate_formatted} listeye eklendi.`;
                this.warning = openWarning(res.open);
                this.q = '';
                await this.load();
            } catch (e) {
                this.errors = e.errors;
                this.formError = Object.keys(e.errors).length ? '' : e.message;
            } finally {
                this.saving = false;
            }
        },

        async remove() {
            this.busy = true;
            this.actionError = '';

            try {
                await api('DELETE', `/api/v1/blocked-plates/${this.removeTarget.id}`);
                this.notice = `${this.removeTarget.plate_formatted} listeden çıkarıldı.`;
                this.warning = '';
                this.removeTarget = null;
                await this.load();
            } catch (e) {
                this.actionError = e.message;
            } finally {
                this.busy = false;
            }
        },
    };
}
