import { api } from './api.js';
import { dateTime } from './format.js';

const LEVEL_BADGE = {
    WARNING: 'badge-amber',
    ERROR: 'badge-red',
    CRITICAL: 'badge-red',
    ALERT: 'badge-red',
    EMERGENCY: 'badge-red',
};

export function platformSystemLog() {
    return {
        items: [],
        meta: { total: 0, shown: 0, truncated: false, size: 0, file: null },
        level: 'error',
        q: '',
        loading: true,
        error: '',

        async init() {
            await this.load();
        },

        badge(level) {
            return LEVEL_BADGE[level] ?? 'badge-gray';
        },

        when(iso) {
            return iso ? dateTime(iso) : '—';
        },

        kb(bytes) {
            return Math.max(1, Math.round(bytes / 1024)) + ' KB';
        },

        async load() {
            this.loading = true;
            this.error = '';

            const params = new URLSearchParams({ level: this.level });

            if (this.q.trim()) {
                params.set('q', this.q.trim());
            }

            try {
                const res = await api('GET', `/api/v1/platform/system-log?${params}`);

                this.items = res.data;
                this.meta = res.meta;
            } catch (e) {
                this.error = e.message;
            } finally {
                this.loading = false;
            }
        },
    };
}
