import { api } from './api.js';
import { ago, dateTime } from './format.js';
import { qs } from './lib.js';

function tone(type) {
    if (type === 'reservation.extension_rejected' || type === 'reservation.cancelled') {
        return 'bg-rose-500';
    }

    if (type === 'reservation.no_show' || type.startsWith('subscription.')) {
        return 'bg-amber-400';
    }

    if (type.startsWith('payment.') || type.startsWith('parking.')) {
        return 'bg-emerald-500';
    }

    return 'bg-indigo-500';
}

/** Üst çubuktaki zil: okunmamış sayısı (dakikada bir) ve son bildirimler. */
export function notificationBell() {
    return {
        open: false,
        count: 0,
        items: [],
        loading: false,
        error: '',

        init() {
            this.refreshCount();
            setInterval(() => this.refreshCount(), 60000);
        },

        async refreshCount() {
            try {
                const res = await api('GET', '/api/v1/notifications/unread-count');

                this.count = res.unread_count;
            } catch (_) {
                // sessizce geç: bir sonraki yoklamada yeniden denenir
            }
        },

        async toggle() {
            this.open = !this.open;

            if (this.open) {
                await this.loadLatest();
            }
        },

        async loadLatest() {
            this.loading = true;
            this.error = '';

            try {
                const res = await api('GET', '/api/v1/notifications');

                this.items = res.data.slice(0, 8);
                this.count = res.unread_count;
            } catch (e) {
                this.error = e.message;
            } finally {
                this.loading = false;
            }
        },

        async read(item) {
            if (item.read) {
                return;
            }

            try {
                const res = await api('POST', `/api/v1/notifications/${item.id}/read`);

                item.read = res.data.read;
                this.count = Math.max(0, this.count - 1);
            } catch (_) {
                // okundu işareti başarısızsa liste değişmeden kalır
            }
        },

        async readAll() {
            try {
                await api('POST', '/api/v1/notifications/read-all');

                this.items.forEach((item) => (item.read = true));
                this.count = 0;
            } catch (e) {
                this.error = e.message;
            }
        },

        ago(iso) {
            return ago(iso);
        },

        tone(type) {
            return tone(type);
        },
    };
}

/** Bildirimler sayfası: tümü / okunmamış, sayfalama, okundu işaretleme. */
export function notificationsPage() {
    return {
        items: [],
        meta: { current_page: 1, last_page: 1, total: 0 },
        unread: 0,
        onlyUnread: false,
        loading: true,
        error: '',

        init() {
            this.load(1);
        },

        async load(page = 1) {
            this.loading = true;
            this.error = '';

            try {
                const res = await api('GET', '/api/v1/notifications' + qs({ page, unread: this.onlyUnread ? 1 : '' }));

                this.items = res.data;
                this.meta = res.meta;
                this.unread = res.unread_count;
            } catch (e) {
                this.error = e.message;
            } finally {
                this.loading = false;
            }
        },

        async setFilter(onlyUnread) {
            this.onlyUnread = onlyUnread;

            await this.load(1);
        },

        async read(item) {
            if (item.read) {
                return;
            }

            try {
                const res = await api('POST', `/api/v1/notifications/${item.id}/read`);

                item.read = res.data.read;
                this.unread = Math.max(0, this.unread - 1);
            } catch (e) {
                this.error = e.message;
            }
        },

        async readAll() {
            try {
                await api('POST', '/api/v1/notifications/read-all');
                await this.load(this.meta.current_page);
            } catch (e) {
                this.error = e.message;
            }
        },

        ago(iso) {
            return ago(iso);
        },

        full(iso) {
            return dateTime(iso);
        },

        tone(type) {
            return tone(type);
        },
    };
}
