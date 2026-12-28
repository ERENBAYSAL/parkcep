import { api } from './api.js';
import { businessStatus, dateTime } from './format.js';

const TYPES = {
    problem: { label: 'Sorun', cls: 'badge-red' },
    suggestion: { label: 'Öneri', cls: 'badge-blue' },
    complaint: { label: 'Şikayet', cls: 'badge-amber' },
    question: { label: 'Soru', cls: 'badge-gray' },
};

const STATUS = {
    new: { label: 'Yeni', cls: 'badge-blue' },
    in_progress: { label: 'İnceleniyor', cls: 'badge-amber' },
    resolved: { label: 'Çözüldü', cls: 'badge-green' },
    closed: { label: 'Kapandı', cls: 'badge-gray' },
};

const PRIORITY = {
    low: { label: 'Düşük', cls: 'badge-gray' },
    normal: { label: 'Normal', cls: 'badge-blue' },
    high: { label: 'Yüksek', cls: 'badge-red' },
};

const ACTIONS = {
    'auth.login': 'Giriş yapıldı',
    'auth.logout': 'Çıkış yapıldı',
    'auth.mfa_enabled': 'İki aşamalı doğrulama etkinleştirildi',
    'auth.mfa_failed': 'Hatalı doğrulama kodu girildi',
    'auth.recovery_codes_regenerated': 'Kurtarma kodları yenilendi',
    'account.password_changed': 'Parola değiştirildi',
    'account.password_reset': 'Parola sıfırlandı',
    'account.profile_updated': 'Profil güncellendi',
    'account.session_revoked': 'Bir oturum kapatıldı',
    'account.sessions_revoked': 'Diğer oturumlar kapatıldı',
    'account.notification_preferences_updated': 'Bildirim tercihleri güncellendi',
    'system_log.viewed': 'Sistem günlüğü görüntülendi',
    'business.created': 'İşletme oluşturuldu',
    'business.registered': 'İşletme başvurusu alındı',
    'business.status_changed': 'İşletme durumu değiştirildi',
    'business.phone_verified': 'Firma telefonu doğrulandı',
    'business.phone_unverified': 'Firma telefonu doğrulaması kaldırıldı',
    'user.two_factor_reset': 'İki aşamalı doğrulama sıfırlandı',
    'user.activation_reissued': 'Aktivasyon kodu yenilendi',
    'feedback.updated': 'Geri bildirim güncellendi',
    'feedback.replied': 'Geri bildirime yanıt verildi',
};

const shared = {
    typeOf: (type) => TYPES[type] ?? { label: type, cls: 'badge-gray' },
    statusOf: (status) => STATUS[status] ?? { label: status, cls: 'badge-gray' },
    priorityOf: (priority) => PRIORITY[priority] ?? { label: priority, cls: 'badge-gray' },
    when: (iso) => dateTime(iso),
    pageLabel(path) {
        const labels = {
            '/dashboard': 'Gösterge paneli',
            '/gate': 'Giriş-Çıkış',
            '/reservations': 'Rezervasyonlar',
            '/parking-lots': 'Otoparklar',
            '/tariffs': 'Tarifeler',
            '/subscriptions': 'Abonelikler',
            '/closures': 'Saatler ve Kapanışlar',
            '/staff': 'Personel',
            '/reports': 'Raporlar',
            '/audit-logs': 'Denetim kayıtları',
            '/account': 'Hesabım',
            '/notifications': 'Bildirimler',
            '/feedback': 'Geri bildirim sayfası',
            '/my/vehicles': 'Araçlarım',
            '/my/subscriptions': 'Aboneliklerim',
            '/my/reservations': 'Rezervasyonlarım',
            '/my/reservations/new': 'Yeni rezervasyon',
            '/my/pickups': 'Teslim yetkililerim',
        };

        if (labels[path]) {
            return labels[path];
        }

        const parent = Object.keys(labels).find((key) => path.startsWith(`${key}/`));

        return parent ? `${labels[parent]} (ayrıntı)` : path;
    },
    err(errors, field) {
        return (errors[field] || [])[0] || '';
    },
};

/** Kenar çubuğu rozeti: gönderen için okunmamış yanıt, platform için açık geri bildirim sayısı. */
export function feedbackBadge(kind) {
    return {
        count: 0,

        async init() {
            if (kind === 'platform-applications') {
                window.addEventListener('applications-changed', (event) => (this.count = event.detail));
            }

            try {
                this.count =
                    kind === 'platform-applications'
                        ? (await api('GET', '/api/v1/platform/overview')).data.businesses.pending
                        : kind === 'platform-feedback'
                        ? (await api('GET', '/api/v1/platform/feedback/summary')).open
                        : (await api('GET', '/api/v1/feedback')).meta.unread;
            } catch (_) {
                this.count = 0;
            }
        },
    };
}

/** Geri bildirimlerim (işletme yöneticisi, personel, müşteri). */
export function feedbackPage() {
    return {
        items: [],
        meta: { current_page: 1, last_page: 1, total: 0, unread: 0 },
        loading: true,
        error: '',
        notice: '',

        formOpen: false,
        form: { type: 'problem', subject: '', body: '' },
        errors: {},
        formError: '',
        busy: false,
        types: Object.entries(TYPES).map(([key, v]) => ({ key, label: v.label })),

        thread: { open: false, loading: false, ticket: null, messages: [], reply: '', busy: false, error: '', reopen: false },

        ...shared,

        async init() {
            await this.load(1);
        },

        fieldError(field) {
            return this.err(this.errors, field);
        },

        async load(page = 1) {
            this.loading = true;
            this.error = '';

            try {
                const res = await api('GET', `/api/v1/feedback?page=${page}`);

                this.items = res.data;
                this.meta = res.meta;
            } catch (e) {
                this.error = e.message;
            } finally {
                this.loading = false;
            }
        },

        /** Geri bildirime hangi sayfadan gelindi (aynı site; geri bildirim sayfasının kendisi sayılmaz). */
        previousPage() {
            try {
                if (!document.referrer) {
                    return null;
                }

                const url = new URL(document.referrer);

                return url.origin !== window.location.origin || url.pathname === window.location.pathname ? null : url.pathname;
            } catch (_) {
                return null;
            }
        },

        openNew() {
            this.form = { type: 'problem', subject: '', body: '' };
            this.errors = {};
            this.formError = '';
            this.formOpen = true;
        },

        async submit() {
            this.busy = true;
            this.errors = {};
            this.formError = '';

            try {
                await api('POST', '/api/v1/feedback', { ...this.form, context: this.previousPage() });

                this.notice = 'Geri bildiriminiz iletildi. Teşekkür ederiz; yanıt geldiğinde burada görünecek.';
                this.formOpen = false;

                await this.load(1);
            } catch (e) {
                this.errors = e.errors || {};
                this.formError = Object.keys(this.errors).length ? '' : e.message;
            } finally {
                this.busy = false;
            }
        },

        async openThread(row) {
            this.thread = { open: true, loading: true, ticket: null, messages: [], reply: '', busy: false, error: '', reopen: false };

            try {
                const res = await api('GET', `/api/v1/feedback/${row.id}`);

                this.thread.ticket = res.data;
                this.thread.messages = res.messages;

                await this.load(this.meta.current_page);
            } catch (e) {
                this.thread.error = e.message;
            } finally {
                this.thread.loading = false;
            }
        },

        async sendReply() {
            if (!this.thread.reply.trim()) {
                return;
            }

            this.thread.busy = true;
            this.thread.error = '';

            try {
                await api('POST', `/api/v1/feedback/${this.thread.ticket.id}/messages`, {
                    body: this.thread.reply,
                    reopen: this.thread.ticket.status === 'resolved',
                });

                this.thread.reply = '';

                await this.openThread(this.thread.ticket);
            } catch (e) {
                this.thread.error = this.err(e.errors || {}, 'body') || e.message;
                this.thread.busy = false;
            }
        },
    };
}

/** Platform yöneticisi: geri bildirim gelen kutusu. */
export function platformFeedback() {
    return {
        items: [],
        meta: { current_page: 1, last_page: 1, total: 0 },
        counts: { new: 0, in_progress: 0, resolved: 0, closed: 0, total: 0, open: 0 },
        loading: true,
        error: '',
        notice: '',

        filters: { status: 'open', type: '', q: '' },
        tabs: [
            ['open', 'Açık'],
            ['new', 'Yeni'],
            ['in_progress', 'İnceleniyor'],
            ['resolved', 'Çözüldü'],
            ['closed', 'Kapandı'],
            ['', 'Tümü'],
        ],
        typeOptions: Object.entries(TYPES).map(([key, v]) => ({ key, label: v.label })),

        detail: { open: false, loading: false, ticket: null, messages: [], reply: '', internal: false, status: '', priority: '', busy: false, error: '', ok: '' },

        ...shared,

        async init() {
            await this.load(1);
        },

        tabCount(key) {
            return key === '' ? this.counts.total : this.counts[key];
        },

        async setStatus(status) {
            this.filters.status = status;

            await this.load(1);
        },

        async load(page = 1) {
            this.loading = true;
            this.error = '';

            const params = new URLSearchParams({ page });

            if (this.filters.status) params.set('status', this.filters.status);
            if (this.filters.type) params.set('type', this.filters.type);
            if (this.filters.q.trim()) params.set('q', this.filters.q.trim());

            try {
                const res = await api('GET', `/api/v1/platform/feedback?${params}`);

                this.items = res.data;
                this.meta = res.meta;
                this.counts = res.counts;
            } catch (e) {
                this.error = e.message;
            } finally {
                this.loading = false;
            }
        },

        async open(row) {
            this.detail = { open: true, loading: true, ticket: null, messages: [], reply: '', internal: false, status: '', priority: '', busy: false, error: '', ok: '' };

            await this.refreshDetail(row.id);
        },

        async refreshDetail(id) {
            this.detail.loading = true;

            try {
                const res = await api('GET', `/api/v1/platform/feedback/${id}`);

                this.detail.ticket = res.data;
                this.detail.messages = res.messages;
                this.detail.status = res.data.status;
                this.detail.priority = res.data.priority;
            } catch (e) {
                this.detail.error = e.message;
            } finally {
                this.detail.loading = false;
            }
        },

        async saveTriage() {
            this.detail.busy = true;
            this.detail.error = '';
            this.detail.ok = '';

            try {
                await api('PATCH', `/api/v1/platform/feedback/${this.detail.ticket.id}`, {
                    status: this.detail.status,
                    priority: this.detail.priority,
                });

                this.detail.ok = 'Durum ve öncelik kaydedildi.';

                await Promise.all([this.refreshDetail(this.detail.ticket.id), this.load(this.meta.current_page)]);
            } catch (e) {
                this.detail.error = e.message;
            } finally {
                this.detail.busy = false;
            }
        },

        async sendReply() {
            if (!this.detail.reply.trim()) {
                return;
            }

            this.detail.busy = true;
            this.detail.error = '';
            this.detail.ok = '';

            try {
                await api('POST', `/api/v1/platform/feedback/${this.detail.ticket.id}/messages`, {
                    body: this.detail.reply,
                    internal: this.detail.internal,
                });

                this.detail.ok = this.detail.internal ? 'İç not eklendi.' : 'Yanıt gönderildi.';
                this.detail.reply = '';

                await Promise.all([this.refreshDetail(this.detail.ticket.id), this.load(this.meta.current_page)]);
            } catch (e) {
                this.detail.error = this.err(e.errors || {}, 'body') || e.message;
            } finally {
                this.detail.busy = false;
            }
        },
    };
}

/** Platform paneli özeti. */
export function platformOverview() {
    return {
        loading: true,
        error: '',
        ov: null,
        feedback: [],
        activity: [],

        ...shared,

        async init() {
            try {
                const [overview, feedback, activity] = await Promise.all([
                    api('GET', '/api/v1/platform/overview'),
                    api('GET', '/api/v1/platform/feedback?status=open&per_page=5'),
                    api('GET', '/api/v1/platform/activity?per_page=6'),
                ]);

                this.ov = overview.data;
                this.feedback = feedback.data;
                this.activity = activity.data;
            } catch (e) {
                this.error = e.message;
            } finally {
                this.loading = false;
            }
        },

        get total() {
            return this.ov ? this.ov.businesses.total : null;
        },

        actionLabel(action) {
            return ACTIONS[action] ?? action;
        },
    };
}

/** İşletme ayrıntısı penceresi (İşletmeler sayfasından açılır). */
export function businessSummary() {
    return {
        ...shared,
        // shared içindeki geri bildirim durumlarının yerine işletme durumları kullanılır.
        statusOf: businessStatus,
        show: false,
        loading: false,
        error: '',
        data: null,

        async open(business) {
            this.show = true;
            this.loading = true;
            this.error = '';
            this.data = null;

            try {
                this.data = (await api('GET', `/api/v1/platform/businesses/${business.id}/summary`)).data;
            } catch (e) {
                this.error = e.message;
            } finally {
                this.loading = false;
            }
        },
    };
}

/** Platform etkinlik kaydı. */
export function platformActivity() {
    return {
        rows: [],
        meta: { current_page: 1, last_page: 1, total: 0 },
        loading: true,
        error: '',

        ...shared,

        async init() {
            await this.load(1);
        },

        async load(page = 1) {
            this.loading = true;
            this.error = '';

            try {
                const res = await api('GET', `/api/v1/platform/activity?page=${page}`);

                this.rows = res.data;
                this.meta = res.meta;
            } catch (e) {
                this.error = e.message;
            } finally {
                this.loading = false;
            }
        },

        actionLabel(action) {
            return ACTIONS[action] ?? action;
        },

        detail(row) {
            const m = row.metadata || {};

            if (row.action === 'business.status_changed') {
                return `${businessStatus(m.from).label} → ${businessStatus(m.to).label}`;
            }

            if (row.action === 'feedback.updated') {
                const after = m.after ?? {};

                return [
                    after.status && `Durum: ${this.statusOf(after.status).label}`,
                    after.priority && `Öncelik: ${this.priorityOf(after.priority).label}`,
                ]
                    .filter(Boolean)
                    .join(' · ');
            }

            if (row.action === 'feedback.replied') {
                return m.internal ? 'İç not' : 'Gönderene yanıt';
            }

            return '';
        },
    };
}
