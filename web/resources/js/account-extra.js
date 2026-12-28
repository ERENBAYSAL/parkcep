import { api } from './api.js';
import { dateTime } from './format.js';

/** Profil bilgileri: ad ve e-posta. E-posta değişimi mevcut parolayı ister. */
export function profileForm(initial) {
    return {
        initial: { ...initial },
        form: { name: initial.name, email: initial.email, current_password: '' },
        errors: {},
        error: '',
        ok: '',
        busy: false,

        get emailChanged() {
            return this.form.email.trim().toLowerCase() !== this.initial.email.toLowerCase();
        },

        get changed() {
            return this.emailChanged || this.form.name.trim() !== this.initial.name;
        },

        fieldError(field) {
            return (this.errors[field] || [])[0] || '';
        },

        async save() {
            this.busy = true;
            this.errors = {};
            this.error = '';
            this.ok = '';

            const body = {};

            if (this.form.name.trim() !== this.initial.name) {
                body.name = this.form.name.trim();
            }

            if (this.emailChanged) {
                body.email = this.form.email.trim();
                body.current_password = this.form.current_password;
            }

            try {
                const res = await api('PATCH', '/api/v1/account/profile', body);

                this.initial = { name: res.data.name, email: res.data.email };
                this.form.current_password = '';
                this.ok = this.emailChanged || body.email
                    ? 'Bilgileriniz güncellendi. Yeni e-posta adresinizi doğrulamanız gerekebilir.'
                    : 'Bilgileriniz güncellendi.';

                // Menüdeki ad da güncellensin.
                setTimeout(() => window.location.reload(), 1200);
            } catch (e) {
                this.errors = e.errors || {};
                this.error = Object.keys(this.errors).length ? '' : e.message;
            } finally {
                this.busy = false;
            }
        },
    };
}

/** Açık oturumlar: web tarayıcıları ve mobil uygulamalar. */
export function accountSessions() {
    return {
        items: [],
        loading: true,
        error: '',
        notice: '',
        busyKey: '',
        confirmOthers: false,
        busyOthers: false,

        async init() {
            await this.load();
        },

        get others() {
            return this.items.filter((item) => !item.current).length;
        },

        when(iso) {
            return iso ? dateTime(iso) : '—';
        },

        async load() {
            this.loading = true;

            try {
                this.items = (await api('GET', '/api/v1/account/sessions')).data;
                this.error = '';
            } catch (e) {
                this.error = e.message;
            } finally {
                this.loading = false;
            }
        },

        async revoke(item) {
            this.busyKey = item.key;
            this.error = '';
            this.notice = '';

            try {
                await api('DELETE', `/api/v1/account/sessions/${item.key}`);

                this.notice = 'Oturum kapatıldı.';

                await this.load();
            } catch (e) {
                this.error = e.message;
            } finally {
                this.busyKey = '';
            }
        },

        async revokeOthers() {
            this.busyOthers = true;
            this.error = '';
            this.notice = '';

            try {
                const res = await api('POST', '/api/v1/account/sessions/revoke-others');

                this.notice = res.revoked > 0 ? `${res.revoked} oturum kapatıldı.` : 'Kapatılacak başka oturum yok.';
                this.confirmOthers = false;

                await this.load();
            } catch (e) {
                this.error = e.message;
            } finally {
                this.busyOthers = false;
            }
        },
    };
}

/** Hesap silme (müşteri). */
export function accountDeletion() {
    return {
        open: false,
        password: '',
        busy: false,
        error: '',
        blockers: null,

        reset() {
            this.password = '';
            this.error = '';
            this.blockers = null;
            this.open = true;
        },

        get blockerText() {
            if (!this.blockers) {
                return '';
            }

            const parts = [];

            if (this.blockers.reservations) parts.push(`${this.blockers.reservations} aktif rezervasyon`);
            if (this.blockers.subscriptions) parts.push(`${this.blockers.subscriptions} aktif abonelik`);
            if (this.blockers.vehicles_inside) parts.push(`otoparkta ${this.blockers.vehicles_inside} araç`);

            return parts.join(', ');
        },

        async submit() {
            this.busy = true;
            this.error = '';
            this.blockers = null;

            try {
                await api('POST', '/api/v1/account/delete', { password: this.password });

                // Tüm oturumlar kapandı: giriş sayfasına dönülür.
                window.location.href = '/login';
            } catch (e) {
                if (e.data && e.data.code === 'account_has_active_items') {
                    this.blockers = e.data.blockers;
                    this.error = e.message;
                } else {
                    this.error = (e.errors && e.errors.password && e.errors.password[0]) || e.message;
                }
            } finally {
                this.busy = false;
            }
        },
    };
}

/** Bildirim tercihleri: kategori bazlı uygulama içi ve e-posta anahtarları. */
export function notificationPreferences() {
    return {
        items: [],
        loading: true,
        busy: false,
        dirty: false,
        error: '',
        ok: '',

        async init() {
            try {
                this.items = (await api('GET', '/api/v1/notification-preferences')).data;
            } catch (e) {
                this.error = e.message;
            } finally {
                this.loading = false;
            }
        },

        mark() {
            this.dirty = true;
            this.ok = '';
        },

        async save() {
            this.busy = true;
            this.error = '';
            this.ok = '';

            const preferences = {};

            for (const item of this.items) {
                preferences[item.key] = item.in_app_editable ? { email: item.email, in_app: item.in_app } : { email: item.email };
            }

            try {
                this.items = (await api('PUT', '/api/v1/notification-preferences', { preferences })).data;
                this.dirty = false;
                this.ok = 'Tercihleriniz kaydedildi.';
            } catch (e) {
                this.error = e.message;
            } finally {
                this.busy = false;
            }
        },
    };
}
