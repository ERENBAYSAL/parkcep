import QRCode from 'qrcode';
import { businessStatus } from './format.js';
import { api, humanize } from './api.js';

/** Açık / koyu / sistem teması. Seçim tarayıcıda saklanır; <html class="dark"> ile uygulanır. */
export function themeSwitcher() {
    return {
        mode: 'system',
        media: null,

        init() {
            try {
                this.mode = localStorage.getItem('theme') || 'system';
            } catch (_) {
                this.mode = 'system';
            }

            this.media = window.matchMedia('(prefers-color-scheme: dark)');
            this.media.addEventListener('change', () => {
                if (this.mode === 'system') {
                    this.apply();
                }
            });
            this.apply();
        },

        set(mode) {
            this.mode = mode;

            try {
                if (mode === 'system') {
                    localStorage.removeItem('theme');
                } else {
                    localStorage.setItem('theme', mode);
                }
            } catch (_) {
                // depolama kapalıysa seçim yalnızca bu sayfa için geçerli olur
            }

            this.apply();
        },

        apply() {
            const dark = this.mode === 'dark' || (this.mode === 'system' && this.media.matches);

            document.documentElement.classList.toggle('dark', dark);
        },
    };
}

/** Giriş gerektirmeyen tek adımlı formlar (aktivasyon, parola sıfırlama...). */
export function postForm(url, initial) {
    return {
        form: { ...initial },
        errors: {},
        message: '',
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
                const res = await api('POST', url, this.form);

                this.message = humanize(res?.message || '');
                this.done = true;
            } catch (e) {
                this.errors = e.errors || {};
                this.error = Object.keys(this.errors).length ? '' : e.message;
            } finally {
                this.loading = false;
            }
        },
    };
}

/** E-posta doğrulama bağlantısı: sayfa açılınca kodu otomatik gönderir. */
export function verifyEmail(email = '', token = '') {
    return {
        state: 'loading',
        message: '',

        async run() {
            if (!email || !token) {
                this.state = 'fail';
                this.message = 'Doğrulama bağlantısı eksik veya hatalı.';

                return;
            }

            try {
                const res = await api('POST', '/api/v1/auth/email/verify', { email, token });

                this.state = 'ok';
                this.message = humanize(res?.message || '');
            } catch (e) {
                this.state = 'fail';
                this.message = e.message;
            }
        },
    };
}

/** Gösterge paneli kartı: bir liste ucundan toplam kayıt sayısını okur. */
export function dashboardStats(url) {
    return {
        total: null,
        error: '',

        async init() {
            try {
                const res = await api('GET', url);

                this.total = res?.meta?.total ?? res?.data?.length ?? 0;
            } catch (e) {
                this.error = e.message;
            }
        },
    };
}

/** 2FA kurulumu: QR kodu tarayıcıda üretilir, gizli anahtar sunucuya geri gönderilmez. */
export function twoFactorSetup(uri, secret) {
    return {
        qr: '',
        secret,

        get grouped() {
            return this.secret.match(/.{1,4}/g)?.join(' ') ?? this.secret;
        },

        async init() {
            try {
                this.qr = await QRCode.toDataURL(uri, { width: 224, margin: 1 });
            } catch (_) {
                this.qr = '';
            }
        },
    };
}

/** Kurtarma kodları sayfası: kopyalama ve .txt olarak indirme. */
export function recoveryCodes(codes) {
    return {
        codes,
        saved: false,
        copied: false,

        async copy() {
            try {
                await navigator.clipboard.writeText(this.codes.join('\n'));
                this.copied = true;
                setTimeout(() => (this.copied = false), 2000);
            } catch (_) {
                // pano erişimi yoksa kullanıcı kodları elle seçebilir
            }
        },

        download() {
            const blob = new Blob([this.codes.join('\n') + '\n'], { type: 'text/plain' });
            const link = document.createElement('a');

            link.href = URL.createObjectURL(blob);
            link.download = 'kurtarma-kodlari.txt';
            link.click();
            URL.revokeObjectURL(link.href);
        },
    };
}

/** Platform yöneticisi: işletme listesi, oluşturma ve aktif/devre dışı yapma. */
export function businessesPage() {
    return {
        items: [],
        meta: { current_page: 1, last_page: 1, total: 0 },
        loading: true,
        error: '',

        createOpen: false,
        form: { name: '', admin_name: '', admin_email: '' },
        errors: {},
        formError: '',
        saving: false,

        result: null,
        copied: '',

        confirm: null,
        toggling: false,
        toggleError: '',

        init() {
            this.load(1);
        },

        async load(page = 1) {
            this.loading = true;
            this.error = '';

            try {
                const res = await api('GET', `/api/v1/platform/businesses?page=${page}`);

                this.items = res.data;
                this.meta = res.meta;
            } catch (e) {
                this.error = e.message || 'Liste yüklenemedi.';
            } finally {
                this.loading = false;
            }
        },

        err(field) {
            return (this.errors[field] || [])[0] || '';
        },

        openCreate() {
            this.form = { name: '', admin_name: '', admin_email: '' };
            this.errors = {};
            this.formError = '';
            this.createOpen = true;
            this.$nextTick(() => this.$refs.name?.focus());
        },

        async create() {
            this.saving = true;
            this.errors = {};
            this.formError = '';

            try {
                const res = await api('POST', '/api/v1/platform/businesses', this.form);

                this.createOpen = false;
                this.result = {
                    business: res.business.name,
                    adminName: res.admin.name,
                    email: res.admin.email,
                    code: res.activation_code,
                    hours: res.activation_expires_in_hours,
                    link: `${window.location.origin}/activate?email=${encodeURIComponent(res.admin.email)}`,
                };

                await this.load(1);
            } catch (e) {
                this.errors = e.errors || {};
                this.formError = Object.keys(this.errors).length ? '' : e.message;
            } finally {
                this.saving = false;
            }
        },

        async copy(key, text) {
            try {
                await navigator.clipboard.writeText(text);
                this.copied = key;
                setTimeout(() => {
                    if (this.copied === key) {
                        this.copied = '';
                    }
                }, 2000);
            } catch (_) {
                // pano erişimi yoksa metin ekranda seçilebilir durumdadır
            }
        },

        statusOf: businessStatus,

        askToggle(business) {
            this.toggleError = '';
            this.confirm = { business, to: business.status === 'active' ? 'disabled' : 'active' };
        },

        async toggle() {
            this.toggling = true;
            this.toggleError = '';

            try {
                const res = await api('PATCH', `/api/v1/platform/businesses/${this.confirm.business.id}/status`, {
                    status: this.confirm.to,
                });

                this.items = this.items.map((item) => (item.id === res.data.id ? res.data : item));
                this.confirm = null;
            } catch (e) {
                this.toggleError = e.message;
            } finally {
                this.toggling = false;
            }
        },

        fmt(iso) {
            return iso ? new Date(iso).toLocaleString('tr-TR', { dateStyle: 'medium', timeStyle: 'short' }) : '';
        },
    };
}
