import { api } from './api.js';
import { toKurus } from './lib.js';

const TYPES = {
    times: 'Giriş / çıkış saati',
    fee: 'Ücret',
    payment_method: 'Ödeme yöntemi',
};

const METHODS = { cash: 'Nakit', card: 'Kart' };

/** ISO -> datetime-local değeri, Türkiye saatiyle. */
function toLocalInput(iso) {
    if (!iso) {
        return '';
    }

    return new Intl.DateTimeFormat('sv-SE', {
        timeZone: 'Europe/Istanbul',
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
        hour: '2-digit',
        minute: '2-digit',
        hourCycle: 'h23',
    })
        .format(new Date(iso))
        .replace(' ', 'T');
}

/** datetime-local değeri (Türkiye saati) -> ISO. Türkiye'de yaz saati uygulaması yok: +03:00. */
function fromLocalInput(value) {
    return value ? new Date(`${value}:00+03:00`).toISOString() : null;
}

const asInput = (kurus) => `${Math.floor(kurus / 100)},${String(kurus % 100).padStart(2, '0')}`;

const blankForm = () => ({
    entry_at: '',
    exit_at: '',
    fee: '',
    payment_method: 'cash',
    settlement_method: 'cash',
    reason: '',
});

/** Giriş-Çıkış sayfasına eklenen düzeltme araçları (gatePage ile birleştirilir). */
export function correctionTools() {
    return {
        corrSummary: {},
        corr: {
            open: false,
            session: null,
            loading: false,
            error: '',
            history: [],
            state: null,
            canCorrect: false,
            type: 'times',
            form: blankForm(),
            errors: {},
            preview: null,
            busy: false,
            ok: '',
        },

        async loadCorrectionSummary() {
            if (this.tab === 'inside' || !this.sessions.length) {
                this.corrSummary = {};

                return;
            }

            try {
                const ids = this.sessions.map((s) => s.id).join(',');
                const res = await api('GET', this.lotUrl(`/corrections/summary?ids=${ids}`));
                const map = {};

                res.data.forEach((item) => {
                    map[item.session_id] = item;
                });

                this.corrSummary = map;
            } catch (_) {
                this.corrSummary = {};
            }
        },

        corrected(session) {
            return !!this.corrSummary[session.id];
        },

        correctedFee(session) {
            return this.corrSummary[session.id]?.fee_formatted ?? '';
        },

        corrTypeLabel(type) {
            return TYPES[type] ?? type;
        },

        corrMethodLabel(method) {
            return METHODS[method] ?? method ?? '—';
        },

        ce(field) {
            return (this.corr.errors[field] || [])[0] || '';
        },

        async openCorrection(session) {
            this.corr = {
                ...this.corr,
                open: true,
                session,
                loading: true,
                error: '',
                history: [],
                state: null,
                canCorrect: false,
                type: 'times',
                form: blankForm(),
                errors: {},
                preview: null,
                busy: false,
                ok: '',
            };

            await this.refreshCorrection();
        },

        async refreshCorrection() {
            this.corr.loading = true;

            try {
                const res = await api('GET', this.lotUrl(`/sessions/${this.corr.session.id}/corrections`));

                this.corr.history = res.data;
                this.corr.state = res.state;
                this.corr.canCorrect = res.can_correct;
                this.resetCorrectionForm();
            } catch (e) {
                this.corr.error = e.message;
            } finally {
                this.corr.loading = false;
            }
        },

        resetCorrectionForm() {
            const state = this.corr.state;

            this.corr.form = {
                entry_at: toLocalInput(state.entry_at),
                exit_at: toLocalInput(state.exit_at),
                fee: asInput(state.fee_kurus),
                payment_method: state.payment_method === 'cash' ? 'card' : 'cash',
                settlement_method: state.payment_method || 'cash',
                reason: '',
            };
            this.corr.preview = null;
            this.corr.errors = {};
        },

        closeCorrection() {
            this.corr.open = false;
        },

        setCorrectionType(type) {
            this.corr.type = type;
            this.corr.preview = null;
            this.corr.errors = {};
        },

        correctionPayload(dryRun) {
            const f = this.corr.form;
            const payload = { type: this.corr.type, reason: f.reason.trim() };

            if (this.corr.type === 'times') {
                payload.entry_at = fromLocalInput(f.entry_at);
                payload.exit_at = fromLocalInput(f.exit_at);
                payload.settlement_method = f.settlement_method;
            } else if (this.corr.type === 'fee') {
                const kurus = toKurus(f.fee);

                if (kurus === null || Number.isNaN(kurus)) {
                    this.corr.errors = { fee_kurus: ['Geçerli bir tutar girin (örn. 60,00).'] };

                    return null;
                }

                payload.fee_kurus = kurus;
                payload.settlement_method = f.settlement_method;
            } else {
                payload.payment_method = f.payment_method;
            }

            if (dryRun) {
                payload.dry_run = true;
            }

            return payload;
        },

        async previewCorrection() {
            this.corr.errors = {};
            this.corr.error = '';
            this.corr.ok = '';

            const payload = this.correctionPayload(true);

            if (payload === null) {
                return;
            }

            this.corr.busy = true;

            try {
                const res = await api('POST', this.lotUrl(`/sessions/${this.corr.session.id}/corrections`), payload);

                this.corr.preview = res.preview;
            } catch (e) {
                this.corr.preview = null;
                this.corr.errors = e.errors || {};
                this.corr.error = Object.keys(this.corr.errors).length ? '' : e.message;
            } finally {
                this.corr.busy = false;
            }
        },

        async saveCorrection() {
            this.corr.errors = {};
            this.corr.error = '';

            const payload = this.correctionPayload(false);

            if (payload === null) {
                return;
            }

            this.corr.busy = true;

            try {
                await api('POST', this.lotUrl(`/sessions/${this.corr.session.id}/corrections`), payload);

                this.corr.ok = 'Düzeltme kaydedildi. Asıl kayıt değişmedi; fark gelir raporunda “Düzeltme” satırı olarak görünür.';
                this.corr.preview = null;

                await this.refreshCorrection();
                await this.loadSessions(this.meta.current_page);
            } catch (e) {
                this.corr.errors = e.errors || {};
                this.corr.error = Object.keys(this.corr.errors).length ? '' : e.message;
            } finally {
                this.corr.busy = false;
            }
        },
    };
}
