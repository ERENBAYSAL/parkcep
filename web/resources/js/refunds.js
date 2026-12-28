import { api } from './api.js';
import { dateTime, formatPlate } from './format.js';
import { qs } from './lib.js';

const MODES = {
    none: 'İade yok',
    fixed_percent: 'Sabit oranlı iade',
    prorated: 'Kullanılmayan süre oranında iade',
};

const STATUS = {
    pending: { label: 'İade bekliyor', cls: 'badge-amber' },
    completed: { label: 'İade yapıldı', cls: 'badge-green' },
    not_eligible: { label: 'İade yok', cls: 'badge-gray' },
};

const METHODS = { cash: 'Nakit', card: 'Kart' };

/** Abonelikler sayfasına eklenen iade araçları (subscriptionsPage ile birleştirilir). */
export function refundTools() {
    return {
        refundSettings: { mode: 'fixed_percent', percent: 100, errors: {}, error: '', ok: '', busy: false },
        refunds: [],
        refundMeta: { current_page: 1, last_page: 1, total: 0 },
        refundFilter: 'pending',
        refundsLoading: false,
        refundsError: '',
        refundNotice: '',

        cancelPreview: null,
        cancelPreviewError: '',

        completeTarget: null,
        completeMethod: 'cash',
        completeNote: '',
        completeBusy: false,
        completeError: '',

        modes: Object.entries(MODES).map(([key, label]) => ({ key, label })),

        refundModeLabel(mode) {
            return MODES[mode] ?? mode;
        },

        refundStatus(refund) {
            return STATUS[refund.status] ?? { label: refund.status, cls: 'badge-gray' };
        },

        methodLabel(method) {
            return METHODS[method] ?? method ?? '—';
        },

        refundPlate(refund) {
            return refund.subscription ? formatPlate(refund.subscription.plate) : '';
        },

        refundWhen(iso) {
            return dateTime(iso);
        },

        refundRuleText() {
            const s = this.currentLot()?.refund_settings;

            if (!s) {
                return '';
            }

            if (s.mode === 'none') {
                return 'İade yok (ödenen tutar kesinti olarak kalır)';
            }

            if (s.mode === 'prorated') {
                return `Kullanılmayan süre oranında, %${s.percent}`;
            }

            return s.percent === 100 ? 'Tam iade (%100)' : `Ödenen tutarın %${s.percent}’i`;
        },

        fillRefundSettings() {
            const s = this.currentLot()?.refund_settings;

            this.refundSettings.mode = s?.mode ?? 'fixed_percent';
            this.refundSettings.percent = s?.percent ?? 100;
            this.refundSettings.errors = {};
            this.refundSettings.error = '';
            this.refundSettings.ok = '';
        },

        refundErr(field) {
            return (this.refundSettings.errors[field] || [])[0] || '';
        },

        async saveRefundSettings() {
            const r = this.refundSettings;

            r.busy = true;
            r.errors = {};
            r.error = '';
            r.ok = '';

            try {
                const res = await api('PATCH', this.lotUrl('/refund-settings'), {
                    mode: r.mode,
                    percent: Number(r.percent),
                });

                this.lots = this.lots.map((lot) => (lot.id === res.data.id ? res.data : lot));
                this.fillRefundSettings();
                this.refundSettings.ok = 'İade kuralı kaydedildi. Yeni iptallere uygulanır; eski iade kayıtları değişmez.';
            } catch (e) {
                r.errors = e.errors || {};
                r.error = Object.keys(r.errors).length ? '' : e.message;
            } finally {
                r.busy = false;
            }
        },

        async loadRefunds(page = 1) {
            this.refundsLoading = true;
            this.refundsError = '';

            try {
                const res = await api(
                    'GET',
                    this.lotUrl('/refunds') + qs({ page, status: this.refundFilter === 'all' ? '' : this.refundFilter }),
                );

                this.refunds = res.data;
                this.refundMeta = res.meta;
            } catch (e) {
                this.refundsError = e.message;
            } finally {
                this.refundsLoading = false;
            }
        },

        async setRefundFilter(filter) {
            this.refundFilter = filter;

            await this.loadRefunds(1);
        },

        // ---- iptal penceresi: kuralin sonucu ------------------------------------------------------

        async openCancel(row) {
            this.cancelTarget = row;
            this.cancelReason = '';
            this.cancelError = '';
            this.cancelPreview = null;
            this.cancelPreviewError = '';

            try {
                const res = await api('GET', this.lotUrl(`/subscriptions/${row.id}/refund-preview`));

                this.cancelPreview = res.data;
            } catch (e) {
                this.cancelPreviewError = e.message;
            }
        },

        async submitCancel() {
            if (!this.cancelReason.trim()) {
                this.cancelError = 'Gerekçe zorunludur.';

                return;
            }

            this.cancelBusy = true;
            this.cancelError = '';

            try {
                const res = await api('POST', this.lotUrl(`/subscriptions/${this.cancelTarget.id}/cancel`), {
                    reason: this.cancelReason.trim(),
                });

                const refund = res.refund;

                this.notice =
                    refund && refund.refund_kurus > 0
                        ? `Abonelik iptal edildi. İade kaydı oluşturuldu: ${refund.refund_formatted} (iade bekliyor).`
                        : 'Abonelik iptal edildi. Kurala göre iade yok.';

                this.cancelTarget = null;
                this.cancelPreview = null;

                await this.load(this.meta.current_page);
                await this.loadRefunds();
            } catch (e) {
                this.cancelError = (e.errors?.reason || [])[0] || e.message;
            } finally {
                this.cancelBusy = false;
            }
        },

        // ---- iadeyi yaptim ------------------------------------------------------------------------

        openComplete(refund) {
            this.completeTarget = refund;
            this.completeMethod = refund.sale_method === 'card' ? 'card' : 'cash';
            this.completeNote = '';
            this.completeError = '';
        },

        async completeRefund() {
            this.completeBusy = true;
            this.completeError = '';

            try {
                await api('POST', this.lotUrl(`/refunds/${this.completeTarget.id}/complete`), {
                    method: this.completeMethod,
                    note: this.completeNote.trim() || null,
                });

                this.refundNotice = 'İade “yapıldı” olarak işaretlendi.';
                this.completeTarget = null;

                await this.loadRefunds(this.refundMeta.current_page);
            } catch (e) {
                this.completeError = e.message;
            } finally {
                this.completeBusy = false;
            }
        },
    };
}
