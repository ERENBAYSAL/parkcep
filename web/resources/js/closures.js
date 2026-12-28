import { api } from './api.js';
import { clock, dateTime, formatPlate, localToIso } from './format.js';
import { compose, lotPicker, qs } from './lib.js';

const DAYS = [
    { weekday: 1, label: 'Pazartesi' },
    { weekday: 2, label: 'Salı' },
    { weekday: 3, label: 'Çarşamba' },
    { weekday: 4, label: 'Perşembe' },
    { weekday: 5, label: 'Cuma' },
    { weekday: 6, label: 'Cumartesi' },
    { weekday: 7, label: 'Pazar' },
];

const defaultDays = () =>
    DAYS.map((d) => ({ ...d, status: d.weekday === 7 ? 'closed' : 'hours', opens_at: '08:00', closes_at: '22:00' }));

const blank = () => ({ starts_at: '', ends_at: '', reason: '' });

/** Otoparkın haftalık çalışma saatleri ve geçici kapanışları (işletme yöneticisi). Çakışan rezervasyonlar asla otomatik iptal edilmez. */
export function closuresPage() {
    return compose(lotPicker(), {
        hours: { mode: 'always', days: defaultDays(), errors: {}, error: '', ok: '', busy: false, conflict: null },

        scope: 'upcoming',
        rows: [],
        loading: false,
        error: '',
        notice: '',

        createOpen: false,
        form: blank(),
        errors: {},
        formError: '',
        saving: false,
        conflict: null,

        cancelTarget: null,
        cancelBusy: false,
        cancelError: '',

        init() {
            this.loadLots();
        },

        async onLotChange() {
            this.notice = '';
            this.fillHours();

            await this.load();
        },

        // ---- haftalık çalışma saatleri ---------------------------------------------------------------

        fillHours() {
            const wh = this.currentLot()?.working_hours;

            this.hours.errors = {};
            this.hours.error = '';
            this.hours.ok = '';
            this.hours.conflict = null;

            if (wh && wh.mode === 'custom') {
                this.hours.mode = 'custom';
                this.hours.days = DAYS.map((d) => {
                    const day = wh.days.find((x) => x.weekday === d.weekday);

                    return {
                        ...d,
                        status: day?.status ?? 'closed',
                        opens_at: day?.opens_at ?? '08:00',
                        closes_at: day?.closes_at ?? '22:00',
                    };
                });
            } else {
                this.hours.mode = 'always';
                this.hours.days = defaultDays();
            }
        },

        hoursState() {
            const wh = this.currentLot()?.working_hours;

            if (!wh) {
                return { open: true, text: '' };
            }

            if (wh.mode !== 'custom') {
                return { open: true, text: '7/24 açık' };
            }

            const when = wh.changes_at ? dateTime(wh.changes_at) : '';

            if (wh.open_now) {
                return { open: true, text: when ? `Şu an açık · ${when} kapanır` : 'Şu an açık' };
            }

            return { open: false, text: when ? `Şu an kapalı · ${when} açılır` : 'Şu an kapalı' };
        },

        dayErr(index, field) {
            return (this.hours.errors[`days.${index}.${field}`] || [])[0] || '';
        },

        hoursGeneralError() {
            return (this.hours.errors.days || this.hours.errors.mode || [])[0] || '';
        },

        copyMonday() {
            const monday = this.hours.days[0];

            this.hours.days.forEach((day, index) => {
                if (index > 0 && index < 5) {
                    day.status = monday.status;
                    day.opens_at = monday.opens_at;
                    day.closes_at = monday.closes_at;
                }
            });
        },

        async saveHours(acknowledge = false) {
            const h = this.hours;

            h.busy = true;
            h.errors = {};
            h.error = '';
            h.ok = '';

            const payload = { mode: h.mode };

            if (h.mode === 'custom') {
                payload.days = h.days.map((d) =>
                    d.status === 'hours'
                        ? { weekday: d.weekday, status: d.status, opens_at: d.opens_at, closes_at: d.closes_at }
                        : { weekday: d.weekday, status: d.status },
                );
            }

            if (acknowledge) {
                payload.acknowledge_conflicts = true;
            }

            try {
                const res = await api('PATCH', this.lotUrl('/working-hours'), payload);

                this.lots = this.lots.map((lot) => (lot.id === res.data.id ? res.data : lot));
                this.fillHours();
                this.hours.ok =
                    res.affected_count > 0
                        ? `Kaydedildi. Etkilenen ${res.affected_count} rezervasyon iptal edilmedi; Rezervasyonlar sayfasından ilgilenin.`
                        : 'Çalışma saatleri kaydedildi.';
            } catch (e) {
                if (e.status === 409 && e.data?.code === 'hours_conflicts') {
                    h.conflict = { count: e.data.affected_count, items: e.data.affected_reservations || [] };
                } else {
                    h.conflict = null;
                    h.errors = e.errors || {};
                    h.error = Object.keys(h.errors).length ? '' : e.message;
                }
            } finally {
                h.busy = false;
            }
        },

        // ---- geçici kapanışlar -----------------------------------------------------------------------

        async load() {
            this.loading = true;
            this.error = '';

            try {
                const res = await api('GET', this.lotUrl('/closures') + qs({ scope: this.scope }));

                this.rows = res.data;
            } catch (e) {
                this.error = e.message;
            } finally {
                this.loading = false;
            }
        },

        async setScope(scope) {
            this.scope = scope;

            await this.load();
        },

        statusOf(c) {
            if (c.cancelled_at) {
                return { label: 'İptal edildi', cls: 'badge-gray' };
            }

            const now = Date.now();

            if (Date.parse(c.ends_at) <= now) {
                return { label: 'Sona erdi', cls: 'badge-gray' };
            }

            return Date.parse(c.starts_at) <= now
                ? { label: 'Şu an kapalı', cls: 'badge-red' }
                : { label: 'Planlandı', cls: 'badge-blue' };
        },

        canCancel(c) {
            return !c.cancelled_at && Date.parse(c.ends_at) > Date.now();
        },

        when(iso) {
            return dateTime(iso);
        },

        time(iso) {
            return clock(iso);
        },

        plate(value) {
            return formatPlate(value);
        },

        err(field) {
            return (this.errors[field] || [])[0] || '';
        },

        openCreate() {
            this.form = blank();
            this.errors = {};
            this.formError = '';
            this.conflict = null;
            this.createOpen = true;
        },

        async create(acknowledge = false) {
            this.errors = {};
            this.formError = '';

            const f = this.form;

            if (!f.starts_at || !f.ends_at) {
                this.errors = {
                    ...(f.starts_at ? {} : { starts_at: ['Başlangıç zamanını girin.'] }),
                    ...(f.ends_at ? {} : { ends_at: ['Bitiş zamanını girin.'] }),
                };

                return;
            }

            const payload = { starts_at: localToIso(f.starts_at), ends_at: localToIso(f.ends_at) };

            if (f.reason.trim()) {
                payload.reason = f.reason.trim();
            }

            if (acknowledge) {
                payload.acknowledge_conflicts = true;
            }

            this.saving = true;

            try {
                const res = await api('POST', this.lotUrl('/closures'), payload);

                this.createOpen = false;
                this.conflict = null;

                this.notice =
                    res.affected_count > 0
                        ? `Kapanış oluşturuldu. Etkilenen ${res.affected_count} rezervasyon iptal edilmedi; Rezervasyonlar sayfasından ilgilenin.`
                        : 'Kapanış oluşturuldu. Bu aralıkta yeni rezervasyon alınmaz.';

                await this.load();
            } catch (e) {
                if (e.status === 409 && e.data?.code === 'closure_conflicts') {
                    this.conflict = {
                        count: e.data.affected_count,
                        items: e.data.affected_reservations || [],
                    };
                } else {
                    this.conflict = null;
                    this.errors = e.errors || {};
                    this.formError = Object.keys(this.errors).length ? '' : e.message;
                }
            } finally {
                this.saving = false;
            }
        },

        openCancel(c) {
            this.cancelTarget = c;
            this.cancelError = '';
        },

        async submitCancel() {
            this.cancelBusy = true;
            this.cancelError = '';

            try {
                await api('DELETE', this.lotUrl(`/closures/${this.cancelTarget.id}`));

                this.notice = 'Kapanış iptal edildi; otopark yeniden rezervasyona açıldı.';
                this.cancelTarget = null;

                await this.load();
            } catch (e) {
                this.cancelError = e.message;
            } finally {
                this.cancelBusy = false;
            }
        },
    });
}
