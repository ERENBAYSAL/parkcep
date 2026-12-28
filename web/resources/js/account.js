import { api } from './api.js';

const blankPassword = () => ({ current_password: '', password: '', password_confirmation: '' });

/** Hesabım: parola değiştirme ve kurtarma kodlarını yenileme. */
export function accountPage(twoFactorEnabled) {
    return {
        twoFactorEnabled,

        pw: blankPassword(),
        pwErrors: {},
        pwError: '',
        pwOk: '',
        pwBusy: false,

        rc: { password: '', code: '' },
        rcErrors: {},
        rcError: '',
        rcBusy: false,
        codes: null,
        copied: false,

        pwErr(field) {
            return (this.pwErrors[field] || [])[0] || '';
        },

        rcErr(field) {
            return (this.rcErrors[field] || [])[0] || '';
        },

        async changePassword() {
            this.pwBusy = true;
            this.pwErrors = {};
            this.pwError = '';
            this.pwOk = '';

            try {
                const res = await api('POST', '/api/v1/auth/password/change', this.pw);

                this.pw = blankPassword();
                this.pwOk = res.message;
            } catch (e) {
                this.pwErrors = e.errors || {};
                this.pwError = Object.keys(this.pwErrors).length ? '' : e.message;
            } finally {
                this.pwBusy = false;
            }
        },

        async regenerate() {
            this.rcBusy = true;
            this.rcErrors = {};
            this.rcError = '';
            this.codes = null;

            try {
                const res = await api('POST', '/api/v1/auth/two-factor/recovery-codes', this.rc);

                this.codes = res.recovery_codes;
                this.rc = { password: '', code: '' };
            } catch (e) {
                this.rcErrors = e.errors || {};
                this.rcError = Object.keys(this.rcErrors).length ? '' : e.message;
            } finally {
                this.rcBusy = false;
            }
        },

        async copy() {
            try {
                await navigator.clipboard.writeText(this.codes.join('\n'));
                this.copied = true;
                setTimeout(() => (this.copied = false), 2000);
            } catch (_) {
                // pano erişimi yoksa kodlar ekranda seçilebilir durumdadır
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
