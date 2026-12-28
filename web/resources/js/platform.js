import { api } from './api.js';

/** Platform yöneticisi: bir işletmenin yönetici hesapları (2FA sıfırlama, aktivasyon kodu). */
export function businessAdmins() {
    return {
        open: false,
        target: null,
        list: [],
        listLoading: false,
        listError: '',
        info: '',

        confirmAdmin: null,
        working: false,

        code: null,
        codeCopied: '',

        show(business) {
            this.target = business;
            this.list = [];
            this.listError = '';
            this.info = '';
            this.open = true;
            this.load();
        },

        async load() {
            this.listLoading = true;
            this.listError = '';

            try {
                const res = await api('GET', `/api/v1/platform/businesses/${this.target.id}/admins`);

                this.list = res.data;
            } catch (e) {
                this.listError = e.message;
            } finally {
                this.listLoading = false;
            }
        },

        statusOf(admin) {
            if (!admin.activated) {
                return { label: 'Aktivasyon bekliyor', cls: 'badge-amber' };
            }

            return admin.is_active ? { label: 'Aktif', cls: 'badge-green' } : { label: 'Pasif', cls: 'badge-red' };
        },

        askReset(admin) {
            this.listError = '';
            this.confirmAdmin = admin;
        },

        async resetTwoFactor() {
            const admin = this.confirmAdmin;

            this.working = true;
            this.listError = '';

            try {
                await api('POST', `/api/v1/platform/businesses/${this.target.id}/admins/${admin.id}/reset-two-factor`);

                this.info = `${admin.name} için iki aşamalı doğrulama sıfırlandı. Bir sonraki girişte yeniden kurulum yapacak.`;
                this.confirmAdmin = null;

                await this.load();
            } catch (e) {
                this.listError = e.message;
            } finally {
                this.working = false;
            }
        },

        async reissue(admin) {
            this.listError = '';
            this.info = '';

            try {
                const res = await api('POST', `/api/v1/platform/businesses/${this.target.id}/admins/${admin.id}/activation`);

                this.code = {
                    name: admin.name,
                    email: admin.email,
                    value: res.activation_code,
                    hours: res.activation_expires_in_hours,
                    link: `${window.location.origin}/activate?email=${encodeURIComponent(admin.email)}`,
                };
            } catch (e) {
                this.listError = e.message;
            }
        },

        async copy(key, text) {
            try {
                await navigator.clipboard.writeText(text);
                this.codeCopied = key;
                setTimeout(() => {
                    if (this.codeCopied === key) {
                        this.codeCopied = '';
                    }
                }, 2000);
            } catch (_) {
                // pano erişimi yoksa metin ekranda seçilebilir durumdadır
            }
        },
    };
}
