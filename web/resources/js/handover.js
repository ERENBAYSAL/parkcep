import { api } from './api.js';
import { dateTime } from './format.js';
import { freshEntry } from './gate.js';
import { formatPhone, isCompletePhone } from './phone.js';
import { printReceipt } from './receipt-print.js';
import { brandOptions, colorOptions, modelOptions } from './vehicle-catalog.js';

const MODES = [
    { key: 'off', label: 'Kapalı' },
    { key: 'strict', label: 'Açık (teslim kodu zorunlu)' },
];

const SOURCE = { walk_in: 'Rezervasyonsuz', reservation: 'Rezervasyon', subscription: 'Abonelik' };
const METHOD = { cash: 'Nakit', card: 'Kart' };

const PHONE_INCOMPLETE = 'Telefon numarasını eksiksiz girin.';

const freshExtra = () => ({ brand: '', model: '', color: '', dropName: '', dropPhone: '' });

const REQUIRED = {
    plate: 'Plakayı girin.',
    code: 'QR kodu okutun veya “QR gösteremiyor” seçeneğini işaretleyin.',
    spot_id: 'Bir park yeri seçin.',
    vehicle_brand: 'Marka seçin.',
    vehicle_model: 'Model seçin.',
    vehicle_color: 'Renk seçin.',
    drop_off_name: 'Aracı bırakan kişinin adını girin.',
    drop_off_phone: 'Telefon numarasını girin.',
};

const freshHandover = () => ({
    code: '',
    exception: false,
    name: '',
    phone: '',
    relation: '',
    reason: '',
    idChecked: false,
    authorizedId: '',
    authorizedList: [],
    error: '',
});

const freshReceipt = () => ({ open: false, loading: false, error: '', data: null, code: null });

/** Giriş-Çıkış sayfasına eklenen araç bilgisi, teslim güvenliği ve fiş araçları (gatePage ile birleştirilir). */
export function handoverTools() {
    return {
        brandOptions,
        modelOptions,
        colorOptions,
        entryExtra: freshExtra(),
        autofilled: '',
        ho: freshHandover(),
        rc: freshReceipt(),
        hoSettings: { mode: 'off', busy: false, ok: '', error: '' },
        handoverModes: MODES,

        // ---- ayar ------------------------------------------------------------------------------

        handoverMode() {
            return this.currentLot()?.handover_mode ?? 'off';
        },

        fillHandoverSettings() {
            this.hoSettings.mode = this.handoverMode();
            this.hoSettings.ok = '';
            this.hoSettings.error = '';
        },

        async saveHandoverMode() {
            const s = this.hoSettings;

            s.busy = true;
            s.ok = '';
            s.error = '';

            try {
                const res = await api('PATCH', this.lotUrl('/handover-settings'), { mode: s.mode });

                this.lots = this.lots.map((lot) => (lot.id === res.data.id ? res.data : lot));
                s.ok = 'Teslim güvenliği ayarı kaydedildi. Yeni girişlere uygulanır.';
            } catch (e) {
                s.error = e.message;
            } finally {
                s.busy = false;
            }
        },

        // ---- giriş -----------------------------------------------------------------------------

        /** Plaka sorgusundan gelen kayıtlı bilgilerle boş alanları doldurur; elle seçilenlere dokunmaz. */
        fillFromLookup() {
            const last = this.lookup?.last;
            const reservation = this.lookup?.reservations[0];
            const vehicle = reservation?.vehicle?.brand ? reservation.vehicle : last?.vehicle;
            this.dropAutofill();

            const x = this.entryExtra;

            if (!x.brand && vehicle?.brand) {
                x.brand = vehicle.brand;
                x.model = vehicle.model ?? '';
                x.color = vehicle.color ?? '';
            }

            const owner = reservation?.customer?.name ?? this.lookup?.subscription?.customer?.name;

            if (!x.dropName) {
                x.dropName = owner ?? last?.drop_off?.name ?? '';
                x.dropPhone ||= !owner || owner === last?.drop_off?.name ? formatPhone(last?.drop_off?.phone) : '';
            }

            this.autofilled = JSON.stringify(x);
        },

        /** Önceki plakadan otomatik gelen bilgiler yeni plakaya taşınmaz; elle değiştirilenler kalır. */
        dropAutofill() {
            if (this.autofilled && this.autofilled === JSON.stringify(this.entryExtra)) {
                this.entryExtra = freshExtra();
            }

            this.autofilled = '';
        },

        vehicleText(session) {
            const v = session?.vehicle;

            return v ? [v.brand, v.model, v.color].filter(Boolean).join(' · ') : '';
        },

        async submitEntry() {
            this.entryErrors = {};
            this.entryError = '';
            this.notice = '';

            if (!this.lookup) {
                await this.doLookup();

                return;
            }

            if (!this.canEnter()) {
                return;
            }

            const x = this.entryExtra;
            const payload = {
                plate: this.normalize(this.entry.plate),
                vehicle_brand: x.brand,
                vehicle_model: x.model,
                vehicle_color: x.color,
                drop_off_name: x.dropName.trim(),
                drop_off_phone: x.dropPhone.trim(),
            };

            if (this.kind() === 'reservation') {
                if (this.entry.waive) {
                    payload.reservation_id = this.ready().id;
                    payload.id_checked = true;
                } else {
                    payload.code = this.entry.code.trim();
                }
            } else if (this.needsSpot()) {
                payload.spot_id = Number(this.entry.spotId) || '';
            }

            if (this.entry.disowned) payload.reservation_disowned = true;

            // Eksik alanların hepsi tek seferde işaretlenir; hiçbiri boşken kayıt gönderilmez.
            const missing = Object.keys(payload).filter((key) => !payload[key]);

            this.entryErrors = Object.fromEntries(missing.map((key) => [key, [REQUIRED[key]]]));

            if (payload.drop_off_phone && !isCompletePhone(payload.drop_off_phone)) {
                this.entryErrors.drop_off_phone = [PHONE_INCOMPLETE];
            }

            if (Object.keys(this.entryErrors).length) {
                this.$nextTick(() => this.$root.querySelector('form .input-error')?.focus());

                return;
            }

            this.entryBusy = true;

            try {
                const res = await api('POST', this.lotUrl('/entries'), payload);
                const session = res.data;

                this.notice = `${session.plate_formatted} girişi kaydedildi${
                    session.parking_spot ? ' · ' + session.parking_spot.code : ''
                }.`;

                this.entry = freshEntry();
                this.entryExtra = freshExtra();
                this.lookup = null;
                this.tab = 'inside';

                await Promise.all([this.loadSessions(1), this.loadSpots(), this.loadArrivals()]);
                await this.openReceipt(session, 'entry', res.pickup_code ?? null);
            } catch (e) {
                this.entryErrors = e.errors || {};
                // Alanı ekranda görünmeyen hatalar formun üstünde gösterilir; hiçbir hata sessiz kalmaz.
                const hidden = Object.keys(this.entryErrors).find((key) => !this.shownFields().includes(key));

                this.entryError = hidden ? this.entryErrors[hidden][0] : Object.keys(this.entryErrors).length ? '' : e.message;
                await this.loadSpots();
            } finally {
                this.entryBusy = false;
            }
        },

        shownFields() {
            const fields = ['vehicle_brand', 'vehicle_model', 'vehicle_color', 'drop_off_name', 'drop_off_phone'];

            if (this.needsSpot()) fields.push('spot_id');
            if (this.kind() === 'reservation') fields.push('code');

            return fields;
        },

        // ---- çıkış / teslim kontrolü -----------------------------------------------------------

        resetHandover() {
            this.ho = freshHandover();
        },

        async loadAuthorizedPickups(session) {
            this.ho.authorizedList = [];

            if (!this.perms.entry || this.handoverMode() === 'off') {
                return;
            }

            try {
                this.ho.authorizedList = (await api('GET', this.lotUrl(`/sessions/${session.id}/authorized-pickups`))).data;
            } catch (_) {
                this.ho.authorizedList = [];
            }
        },

        handoverPayload() {
            const h = this.ho;
            const payload = {};

            if (this.handoverMode() === 'off') {
                return payload;
            }

            if (h.exception) {
                payload.pickup_name = h.name.trim();
                payload.exception_reason = h.reason.trim();
                payload.id_checked = h.idChecked;

                if (h.phone.trim()) payload.pickup_phone = h.phone.trim();
                if (h.relation.trim()) payload.pickup_relation = h.relation.trim();
            } else if (h.authorizedId) {
                payload.authorized_pickup_id = Number(h.authorizedId);
                payload.id_checked = h.idChecked;
            } else {
                if (h.code.trim()) payload.pickup_code = h.code.trim();
                if (h.name.trim()) payload.pickup_name = h.name.trim();
            }

            return payload;
        },

        /** Teslim bilgisi çıkış için yeterli değilse nedeni; yeterliyse boş. */
        handoverProblem() {
            const h = this.ho;

            if (this.handoverMode() === 'off') {
                return '';
            }

            if (h.exception) {
                if (h.name.trim().length < 3) return 'Teslim alan kişinin adını ve soyadını girin.';
                if (h.phone && !isCompletePhone(h.phone)) return PHONE_INCOMPLETE;
                if (h.reason.trim().length < 5) return 'Gerekçeyi yazın.';
                if (!h.idChecked) return 'Teslim alanın kimliğini kontrol ettiğinizi işaretleyin.';

                return '';
            }

            if (h.authorizedId) {
                return h.idChecked ? '' : 'Teslim alanın kimliğini kontrol ettiğinizi işaretleyin.';
            }

            return /^\d{6}$/.test(h.code.trim()) ? '' : '6 haneli teslim kodunu girin. Kod doğru değilse çıkış yapılamaz.';
        },

        async completeExit() {
            this.ho.error = this.handoverProblem();

            if (this.ho.error) {
                return;
            }

            this.exit.busy = true;
            this.exit.error = '';

            const session = this.exit.session;

            try {
                await api('POST', this.lotUrl(`/sessions/${session.id}/exit`), this.handoverPayload());

                this.closeExit();
                this.resetHandover();
                this.notice = `${session.plate_formatted} çıkışı tamamlandı.`;

                await Promise.all([this.loadSessions(1), this.loadSpots()]);
                await this.openReceipt(session, 'exit');
            } catch (e) {
                const first = e.errors ? Object.values(e.errors)[0]?.[0] : null;

                // Kod/teslim hataları ilgili bölümde, diğerleri pencerenin başında görünür.
                if (/^(pickup|handover|authorized_pickup)/.test(e.data?.code ?? '') || e.errors?.pickup_phone) {
                    this.ho.error = first || e.message;
                } else {
                    this.exit.error = first || e.message;
                }

                this.exit.busy = false;
            }
        },

        // ---- fiş -------------------------------------------------------------------------------

        async openReceipt(session, type = null, code = null) {
            this.rc = { ...freshReceipt(), open: true, loading: true, code };

            try {
                const res = await api('GET', this.lotUrl(`/sessions/${session.id}/receipt`) + (type ? `?type=${type}` : ''));

                this.rc.data = res.data;
            } catch (e) {
                this.rc.error = e.message;
            } finally {
                this.rc.loading = false;
            }
        },

        closeReceipt() {
            this.rc = freshReceipt();
        },

        printReceipt() {
            printReceipt(this.$root.querySelector('.receipt'));
        },

        receiptRows() {
            const d = this.rc.data;

            if (!d) {
                return [];
            }

            const rows = [['Plaka', d.plate_formatted]];
            const vehicle = [d.vehicle.brand, d.vehicle.model, d.vehicle.color].filter(Boolean).join(' ');

            if (vehicle) rows.push(['Araç', vehicle]);

            rows.push(['Park yeri', d.spot || '—']);
            rows.push(['Giriş', dateTime(d.entry_at)]);

            if (d.type === 'exit') {
                rows.push(['Çıkış', dateTime(d.exit_at)]);
                rows.push(['Süre', this.durationText(d.duration_minutes)]);
            }

            rows.push(['Tür', SOURCE[d.source] ?? d.source]);

            if (d.drop_off.name) {
                rows.push(['Bırakan', d.drop_off.name + (d.drop_off.phone ? ' · ' + d.drop_off.phone.replaceAll(' ', '\u00a0') : '')]);
            }

            if (d.type === 'exit') {
                if (d.fee.campaign) {
                    rows.push(['Tutar', d.fee.campaign.gross_formatted]);
                    rows.push(['Kampanya', `${d.fee.campaign.name} · -${d.fee.campaign.discount_formatted}`]);
                }

                rows.push(['Ücret', d.fee.formatted + (d.fee.corrected ? ' (düzeltildi)' : '')]);

                if (d.payment) {
                    rows.push(['Ödeme', (METHOD[d.payment.method] ?? d.payment.method) + ' · ' + d.payment.amount_formatted]);
                }

                const h = d.handover;

                if (h && h.type === 'code') {
                    rows.push(['Teslim', 'Teslim koduyla doğrulandı' + (h.name ? ' · ' + h.name : '')]);
                } else if (h && h.type === 'exception') {
                    rows.push(['Teslim', 'İSTİSNA · ' + h.name + (h.relation ? ' (' + h.relation + ')' : '')]);
                    rows.push(['Gerekçe', h.reason]);
                } else if (h && h.type === 'authorized') {
                    rows.push(['Teslim', 'Kayıtlı yetkili · ' + h.name + (h.relation ? ' (' + h.relation + ')' : '')]);
                } else if (h && h.type === 'unverified' && h.name) {
                    rows.push(['Teslim alan', h.name]);
                }
            }

            return rows;
        },

        durationText(minutes) {
            const days = Math.floor(minutes / 1440);
            const hours = Math.floor((minutes % 1440) / 60);

            return [days && `${days} gün`, hours && `${hours} sa`, `${minutes % 60} dk`].filter(Boolean).join(' ');
        },

        receiptWhen(iso) {
            return dateTime(iso);
        },
    };
}
