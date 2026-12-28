import { api } from './api.js';

const PERMISSIONS = [
    { key: 'vehicle_entry_exit', label: 'Araç giriş-çıkış', hint: 'Girişleri ve çıkışları yapar, rezervasyonu uzatır, plakaları görür.' },
    { key: 'qr_verify', label: 'QR doğrulama', hint: 'Rezervasyon QR kodlarını doğrular.' },
    { key: 'record_payment', label: 'Ödeme kaydı', hint: 'Ödeme kaydı oluşturur ve beklemedeki kaydı iptal eder.' },
    { key: 'edit_spots', label: 'Park yeri düzenleme', hint: 'Park yeri ekler, düzenler, hizmet dışı bırakır.' },
    { key: 'view_revenue_reports', label: 'Gelir raporları', hint: 'Gelir ve ödemeler raporunu görür.' },
];

const blankEditor = () => ({
    open: false,
    mode: 'create',
    id: null,
    name: '',
    email: '',
    permissions: [],
    lots: [],
    errors: {},
    error: '',
    busy: false,
});

/** Personel yönetimi (işletme yöneticisi): hesap, izin ve otopark ataması, aktivasyon kodu. */
export function staffPage() {
    return {
        permissionDefs: PERMISSIONS,
        rows: [],
        lots: [],
        meta: { current_page: 1, last_page: 1, total: 0 },
        loading: true,
        error: '',
        notice: '',

        editor: blankEditor(),
        result: null,
        copied: '',

        toggleTarget: null,
        toggleBusy: false,
        toggleError: '',

        async init() {
            try {
                const lots = await api('GET', '/api/v1/parking-lots');

                this.lots = lots.data;
            } catch (e) {
                this.error = e.message;
            }

            await this.load(1);
        },

        async load(page = 1) {
            this.loading = true;
            this.error = '';

            try {
                const res = await api('GET', `/api/v1/staff?page=${page}`);

                this.rows = res.data;
                this.meta = res.meta;
            } catch (e) {
                this.error = e.message;
            } finally {
                this.loading = false;
            }
        },

        lotName(id) {
            return this.lots.find((lot) => lot.id === id)?.name ?? `#${id}`;
        },

        permLabel(key) {
            return PERMISSIONS.find((p) => p.key === key)?.label ?? key;
        },

        statusOf(s) {
            if (!s.activated) {
                return { label: 'Aktivasyon bekliyor', cls: 'badge-amber' };
            }

            return s.is_active ? { label: 'Aktif', cls: 'badge-green' } : { label: 'Pasif', cls: 'badge-red' };
        },

        fe(name) {
            const entry = Object.entries(this.editor.errors).find(([key]) => key === name || key.startsWith(`${name}.`));

            return entry ? entry[1][0] : '';
        },

        openCreate() {
            this.editor = { ...blankEditor(), open: true };
        },

        openEdit(s) {
            this.editor = {
                ...blankEditor(),
                open: true,
                mode: 'edit',
                id: s.id,
                name: s.name,
                email: s.email,
                permissions: [...s.permissions],
                lots: [...s.parking_lot_ids],
            };
        },

        async saveEditor() {
            const ed = this.editor;

            ed.busy = true;
            ed.errors = {};
            ed.error = '';

            const body = {
                name: ed.name,
                permissions: ed.permissions,
                parking_lot_ids: ed.lots.map(Number),
            };

            try {
                if (ed.mode === 'create') {
                    const res = await api('POST', '/api/v1/staff', { ...body, email: ed.email.trim() });

                    this.editor.open = false;
                    this.result = this.makeResult(res.staff.name, res.staff.email, res);
                } else {
                    await api('PATCH', `/api/v1/staff/${ed.id}`, body);

                    this.editor.open = false;
                    this.notice = 'Personel güncellendi.';
                }

                await this.load(this.meta.current_page || 1);
            } catch (e) {
                ed.errors = e.errors || {};
                ed.error = Object.keys(ed.errors).length ? '' : e.message;
            } finally {
                ed.busy = false;
            }
        },

        makeResult(name, email, res) {
            return {
                name,
                email,
                code: res.activation_code,
                hours: res.activation_expires_in_hours,
                link: `${window.location.origin}/activate?email=${encodeURIComponent(email)}`,
            };
        },

        async resend(s) {
            this.notice = '';

            try {
                const res = await api('POST', `/api/v1/staff/${s.id}/activation`);

                this.result = this.makeResult(s.name, s.email, res);
            } catch (e) {
                this.error = e.message;
            }
        },

        askToggle(s) {
            this.toggleError = '';
            this.toggleTarget = s;
        },

        async toggle() {
            const s = this.toggleTarget;

            this.toggleBusy = true;
            this.toggleError = '';

            try {
                await api('PATCH', `/api/v1/staff/${s.id}`, { is_active: !s.is_active });

                this.notice = s.is_active
                    ? `${s.name} devre dışı bırakıldı; açık oturumları kapandı.`
                    : `${s.name} yeniden etkinleştirildi.`;
                this.toggleTarget = null;

                await this.load(this.meta.current_page || 1);
            } catch (e) {
                this.toggleError = e.message;
            } finally {
                this.toggleBusy = false;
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
    };
}
