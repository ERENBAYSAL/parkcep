import { api } from './api.js';
import { istDate, money } from './format.js';
import { toKurus } from './lib.js';

const STATE = {
    active: { label: 'Yayında', cls: 'badge-green' },
    planned: { label: 'Planlandı', cls: 'badge-blue' },
    paused: { label: 'Durduruldu', cls: 'badge-amber' },
    ended: { label: 'Sona erdi', cls: 'badge-gray' },
};

const AUDIENCE = { all: 'Tüm araçlar', reservation: 'Yalnızca rezervasyonlular', walk_in: 'Yalnızca rezervasyonsuzlar' };
const DAYS = ['Pzt', 'Sal', 'Çar', 'Per', 'Cum', 'Cmt', 'Paz'];
const STAYS = [0, 60, 120, 180, 240, 360, 720, 1440];
const SAMPLE = 50000;

const PRESETS = [
    { label: 'Hafta sonu', form: { name: 'Hafta sonu indirimi', type: 'percent', value: '20', weekdays: [6, 7] } },
    { label: 'Rezervasyona özel', form: { name: 'Rezervasyona özel', type: 'percent', value: '10', audience: 'reservation' } },
    { label: 'Uzun kalana', form: { name: 'Uzun kalana indirim', type: 'amount', value: '100', min_minutes: 360 } },
];

const blank = () => ({
    id: null,
    name: '',
    type: 'percent',
    value: '',
    audience: 'all',
    min_minutes: 0,
    weekdays: [],
    starts_on: istDate(),
    ends_on: istDate(30),
    lots: [],
});

const shortDate = (date) =>
    new Date(`${date}T12:00:00+03:00`).toLocaleDateString('tr-TR', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'Europe/Istanbul' });

/** Kampanyalar (işletme yöneticisi): oluşturma, düzenleme, durdurma ve silme. */
export function campaignsPage() {
    return {
        items: [],
        lots: [],
        loading: true,
        error: '',
        notice: '',

        days: DAYS,
        audiences: Object.entries(AUDIENCE).map(([key, label]) => ({ key, label })),
        stays: STAYS,
        presets: PRESETS,

        formOpen: false,
        form: blank(),
        errors: {},
        formError: '',
        saving: false,

        removeTarget: null,
        busy: false,
        actionError: '',

        async init() {
            await this.load();

            try {
                this.lots = (await api('GET', '/api/v1/parking-lots')).data;
            } catch (_) {
                this.lots = [];
            }
        },

        async load() {
            this.error = '';

            try {
                this.items = (await api('GET', '/api/v1/campaigns')).data;
            } catch (e) {
                this.error = e.message;
            } finally {
                this.loading = false;
            }
        },

        // ---- görünüm ---------------------------------------------------------------------------

        stateOf(c) {
            return STATE[c.state];
        },

        big(type, value) {
            if (type === 'percent') return `%${value || '0'}`;

            return money(value).replace(',00', '');
        },

        stayLabel(minutes) {
            return minutes ? `En az ${minutes % 60 ? `${minutes} dakika` : `${minutes / 60} saat`} kalanlar` : 'Süre koşulu yok';
        },

        dayText(weekdays) {
            const list = [...weekdays].sort((a, b) => a - b);

            if (!list.length || list.length === 7) return 'Her gün';
            if (list.join() === '1,2,3,4,5') return 'Hafta içi';
            if (list.join() === '6,7') return 'Hafta sonu';

            return list.map((d) => DAYS[d - 1]).join(', ');
        },

        range(from, to) {
            return from && to ? (from === to ? shortDate(from) : `${shortDate(from)} – ${shortDate(to)}`) : '';
        },

        lotText(lots) {
            return lots.length ? lots.map((l) => l.name).join(', ') : 'Tüm otoparklar';
        },

        rules(c) {
            return [AUDIENCE[c.audience], this.dayText(c.weekdays), c.min_minutes ? this.stayLabel(c.min_minutes) : '', this.lotText(c.parking_lots)].filter(Boolean);
        },

        /** Formdaki indirim: kuruş veya yüzde; geçersizse null. */
        formValue() {
            const f = this.form;

            if (f.type === 'percent') return /^\d{1,3}$/.test(String(f.value).trim()) ? Number(f.value) : null;

            const kurus = toKurus(f.value);

            return Number.isInteger(kurus) ? kurus : null;
        },

        example() {
            const value = this.formValue();

            if (!value) return '';

            const discount = Math.min(SAMPLE, this.form.type === 'percent' ? Math.round((SAMPLE * value) / 100) : value);

            return `Örnek: ${money(SAMPLE)} tutan park ${money(SAMPLE - discount)} olur.`;
        },

        // ---- form ------------------------------------------------------------------------------

        openCreate(preset = null) {
            this.form = { ...blank(), ...(preset?.form ?? {}) };
            this.resetForm();
        },

        openEdit(c) {
            this.form = {
                id: c.id,
                name: c.name,
                type: c.discount_type,
                value: c.discount_type === 'percent' ? String(c.discount_value) : String(c.discount_value / 100).replace('.', ','),
                audience: c.audience,
                min_minutes: c.min_minutes,
                weekdays: [...c.weekdays],
                starts_on: c.starts_on,
                ends_on: c.ends_on,
                lots: c.parking_lots.map((l) => l.id),
            };
            this.resetForm();
        },

        resetForm() {
            this.errors = {};
            this.formError = '';
            this.formOpen = true;
        },

        toggleDay(day) {
            const list = this.form.weekdays;

            this.form.weekdays = list.includes(day) ? list.filter((d) => d !== day) : [...list, day];
        },

        err(field) {
            return (this.errors[field] || [])[0] || '';
        },

        async save() {
            const f = this.form;

            this.saving = true;
            this.errors = {};
            this.formError = '';

            try {
                await api(f.id ? 'PUT' : 'POST', '/api/v1/campaigns' + (f.id ? `/${f.id}` : ''), {
                    name: f.name.trim(),
                    discount_type: f.type,
                    discount_value: this.formValue(),
                    audience: f.audience,
                    min_minutes: Number(f.min_minutes),
                    weekdays: f.weekdays,
                    starts_on: f.starts_on,
                    ends_on: f.ends_on,
                    parking_lot_ids: f.lots.map(Number),
                });

                this.formOpen = false;
                this.notice = f.id ? 'Kampanya güncellendi. Yeni koşullar bundan sonraki girişlere uygulanır.' : 'Kampanya oluşturuldu.';
                await this.load();
            } catch (e) {
                this.errors = e.errors || {};
                this.formError = Object.keys(this.errors).some((key) => /^(parking_lot|weekdays|min_minutes|audience)/.test(key))
                    ? Object.values(this.errors)[0][0]
                    : Object.keys(this.errors).length ? '' : e.message;
            } finally {
                this.saving = false;
            }
        },

        async setPaused(c, paused) {
            this.busy = true;
            this.error = '';

            try {
                await api('PATCH', `/api/v1/campaigns/${c.id}/status`, { paused });
                this.notice = paused
                    ? `${c.name} durduruldu. İçerideki araçlar girişteki indirimini korur.`
                    : `${c.name} yeniden başladı.`;
                await this.load();
            } catch (e) {
                this.error = e.message;
            } finally {
                this.busy = false;
            }
        },

        async remove() {
            this.busy = true;
            this.actionError = '';

            try {
                await api('DELETE', `/api/v1/campaigns/${this.removeTarget.id}`);
                this.notice = `${this.removeTarget.name} silindi.`;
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
