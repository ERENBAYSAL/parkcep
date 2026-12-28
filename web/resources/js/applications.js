import { api } from './api.js';
import { ago, dateTime } from './format.js';
import { qs } from './lib.js';
import { formatPhone } from './phone.js';

const TABS = [
    { key: 'pending', label: 'Bekleyenler', empty: 'Bekleyen başvuru yok.' },
    { key: 'approved', label: 'Onaylananlar', empty: 'Henüz onaylanan başvuru yok.' },
    { key: 'rejected', label: 'Reddedilenler', empty: 'Reddedilen başvuru yok.' },
];

/** İşletme başvuruları (platform yöneticisi): inceleme, onay ve gerekçeli ret. */
export function applicationsPage() {
    return {
        tabs: TABS,
        tab: 'pending',
        search: '',
        items: [],
        counts: {},
        meta: { current_page: 1, last_page: 1, total: 0 },
        loading: true,
        error: '',
        notice: '',

        review: null, // { app, to }
        reason: '',
        reviewError: '',
        busy: false,

        init() {
            this.load(1);
        },

        async load(page = 1) {
            this.loading = true;
            this.error = '';

            try {
                const res = await api('GET', '/api/v1/platform/applications' + qs({ status: this.tab, search: this.search.trim(), page }));

                this.items = res.data;
                this.meta = res.meta;
                this.counts = res.counts;
                window.dispatchEvent(new CustomEvent('applications-changed', { detail: res.counts.pending }));
            } catch (e) {
                this.error = e.message;
            } finally {
                this.loading = false;
            }
        },

        setTab(key) {
            this.tab = key;
            this.items = [];

            return this.load(1);
        },

        emptyText() {
            return this.search.trim() ? 'Aramanızla eşleşen başvuru yok.' : TABS.find((t) => t.key === this.tab).empty;
        },

        phone(value) {
            return formatPhone(value);
        },

        ago,
        when: dateTime,

        async setPhoneVerified(app, verified) {
            this.busy = true;
            this.error = '';

            try {
                const res = await api('PATCH', `/api/v1/platform/businesses/${app.id}/phone-verification`, { verified });

                this.items = this.items.map((item) => (item.id === app.id ? res.data : item));
            } catch (e) {
                this.error = e.message;
            } finally {
                this.busy = false;
            }
        },

        /** Onay penceresindeki uyarı; iki bilgi de doğrulanmışsa boş. */
        unverifiedText(app) {
            const missing = [!app.phone_verified && 'telefonu', !app.email_verified && 'e-posta adresi'].filter(Boolean);

            return missing.length ? `Firmanın ${missing.join(' ve ')} henüz doğrulanmadı.` : '';
        },

        ask(app, to) {
            this.review = { app, to };
            this.reason = '';
            this.reviewError = '';
        },

        async submitReview() {
            const { app, to } = this.review;

            this.busy = true;
            this.reviewError = '';

            try {
                await api('PATCH', `/api/v1/platform/businesses/${app.id}/status`, {
                    status: to,
                    ...(to === 'rejected' ? { reason: this.reason.trim() } : {}),
                });

                this.notice = `${app.name} başvurusu ${to === 'active' ? 'onaylandı' : 'reddedildi'}. Firmaya e-posta gönderildi.`;
                this.review = null;
                await this.load(1);
            } catch (e) {
                this.reviewError = (e.errors?.reason || e.errors?.status || [])[0] || e.message;
            } finally {
                this.busy = false;
            }
        },
    };
}
