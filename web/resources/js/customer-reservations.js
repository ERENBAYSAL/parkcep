import QRCode from 'qrcode';
import { api } from './api.js';
import { carPaint } from './car.js';
import { clock, dateTime, dayOf, formatPlate, monthOf } from './format.js';

const IST = 'Europe/Istanbul';

const STATUS = {
    confirmed: { label: 'Onaylı', cls: 'badge-blue' },
    in_progress: { label: 'Araç içeride', cls: 'badge-green' },
    completed: { label: 'Tamamlandı', cls: 'badge-gray' },
    cancelled: { label: 'İptal', cls: 'badge-red' },
    no_show: { label: 'Gelmedi', cls: 'badge-amber' },
};

const CONFLICT_REASON = {
    spot_reserved: 'Park yeri bu sürede başka bir rezervasyona ayrılmış.',
    spot_subscription: 'Park yeri bu sürede bir aboneye ayrılmış.',
    lot_closed: 'Otopark bu sürede geçici olarak kapalı.',
    outside_hours: 'Uzatma otoparkın çalışma saatleri dışına taşıyor.',
    vehicle_conflict: 'Aracınızın bu sürede başka bir rezervasyonu var.',
};

// Sunucu doğrulama mesajları ASCII yazıldığı için bilinenler Türkçe karakterli hâline çevrilir.
const TR = [
    [/^Bitis zamani baslangictan sonra olmali\.$/, 'Bitiş zamanı başlangıçtan sonra olmalı.'],
    [/^Baslangic zamani gecmiste olamaz\.$/, 'Başlangıç zamanı geçmişte olamaz.'],
    [/^En fazla (\d+) gun sonrasina rezervasyon yapilabilir\.$/, 'En fazla $1 gün sonrasına rezervasyon yapılabilir.'],
    [/^Sure su seceneklerden biri olmali \(dakika\): (.*)\.$/, 'Süre şu seçeneklerden biri olmalı (dakika): $1.'],
    [/^Sure en az (\d+) dakika olmali\.$/, 'Süre en az $1 dakika olmalı.'],
    [/^Sure en fazla (\d+) dakika olabilir\.$/, 'Süre en fazla $1 dakika olabilir.'],
    [/^Otopark su an rezervasyona kapali\.$/, 'Otopark şu an rezervasyona kapalı.'],
    [/^Arac bulunamadi\.$/, 'Araç bulunamadı.'],
];

function tr(text) {
    for (const [pattern, out] of TR) {
        if (pattern.test(text)) {
            return text.replace(pattern, out);
        }
    }

    return text;
}

function firstError(errors) {
    const first = Object.values(errors || {})[0];

    return first && first[0] ? tr(first[0]) : '';
}

/** Türkiye saatiyle datetime-local değeri. */
function toLocalInput(date) {
    return new Intl.DateTimeFormat('sv-SE', {
        timeZone: IST,
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
        hour: '2-digit',
        minute: '2-digit',
        hourCycle: 'h23',
    })
        .format(date)
        .replace(' ', 'T');
}

/** datetime-local değeri (Türkiye saati) -> Date. Türkiye'de yaz saati uygulaması yok: +03:00. */
function fromLocalInput(value) {
    return new Date(`${value}:00+03:00`);
}

const qrImage = (text) =>
    QRCode.toDataURL(text, { margin: 1, width: 260, color: { dark: '#0b1f3a', light: '#ffffff' } });

/** Rezervasyonlarım: yaklaşan / geçmiş, QR kodu, uzatma ve iptal. */
export function customerReservations() {
    return {
        tab: 'upcoming',
        rows: [],
        loading: true,
        error: '',
        notice: '',

        qr: { open: false, row: null, image: '' },
        ext: { open: false, row: null, extra: 30, busy: false, error: '', max: null },
        cancel: { open: false, row: null, reason: '', busy: false, error: '' },

        day: dayOf,
        month: monthOf,

        async init() {
            await this.load();
        },

        async load() {
            this.loading = true;
            this.error = '';

            const statuses = this.tab === 'upcoming' ? ['confirmed', 'in_progress'] : ['completed', 'cancelled', 'no_show'];

            try {
                const results = await Promise.all(statuses.map((s) => api('GET', `/api/v1/reservations?status=${s}`)));
                const rows = results.flatMap((r) => r.data);

                rows.sort((a, b) =>
                    this.tab === 'upcoming'
                        ? new Date(a.starts_at) - new Date(b.starts_at)
                        : new Date(b.starts_at) - new Date(a.starts_at),
                );

                this.rows = rows;
            } catch (e) {
                this.error = e.message;
            } finally {
                this.loading = false;
            }
        },

        async setTab(tab) {
            this.tab = tab;

            await this.load();
        },

        statusOf(status) {
            return STATUS[status] ?? { label: status, cls: 'badge-gray' };
        },

        when(iso) {
            return dateTime(iso);
        },

        clock(iso) {
            return clock(iso);
        },

        plate(value) {
            return formatPlate(value);
        },

        canExtend(row) {
            return ['confirmed', 'in_progress'].includes(row.status) && new Date(row.ends_at) > new Date();
        },

        // ---- QR ----------------------------------------------------------------------------------

        async openQr(row) {
            if (!row.qr_code) {
                return;
            }

            this.qr = { open: true, row, image: await qrImage(row.qr_code) };
        },

        // ---- uzatma ------------------------------------------------------------------------------

        openExtend(row) {
            this.ext = { open: true, row, extra: 30, busy: false, error: '', max: null };
        },

        async submitExtend() {
            this.ext.busy = true;
            this.ext.error = '';
            this.ext.max = null;

            try {
                const res = await api('POST', `/api/v1/reservations/${this.ext.row.id}/extend`, {
                    extra_minutes: Number(this.ext.extra),
                });

                this.notice = `Rezervasyon uzatıldı. Yeni bitiş: ${dateTime(res.data.ends_at)}.`;
                this.ext.open = false;

                await this.load();
            } catch (e) {
                if (e.data && e.data.code === 'extension_conflict') {
                    this.ext.error = CONFLICT_REASON[e.data.reason] ?? 'Uzatma çakışma nedeniyle yapılamadı.';
                    this.ext.max = e.data.max_extra_minutes > 0 ? e.data.max_extra_minutes : null;
                } else {
                    this.ext.error = firstError(e.errors) || e.message;
                }
            } finally {
                this.ext.busy = false;
            }
        },

        async applyMaxExtension() {
            this.ext.extra = this.ext.max;

            await this.submitExtend();
        },

        // ---- iptal -------------------------------------------------------------------------------

        openCancel(row) {
            this.cancel = { open: true, row, reason: '', busy: false, error: '' };
        },

        async submitCancel() {
            this.cancel.busy = true;
            this.cancel.error = '';

            try {
                await api('POST', `/api/v1/reservations/${this.cancel.row.id}/cancel`, {
                    reason: this.cancel.reason.trim() || null,
                });

                this.notice = 'Rezervasyon iptal edildi.';
                this.cancel.open = false;

                await this.load();
            } catch (e) {
                this.cancel.error = e.message;
            } finally {
                this.cancel.busy = false;
            }
        },
    };
}

/** Yeni rezervasyon: otopark -> zaman ve araç -> park planından yer -> kilit ve onay -> QR. */
export function newReservation() {
    return {
        step: 1,
        steps: ['Otopark', 'Zaman ve araç', 'Park yeri', 'Onay'],

        lots: [],
        lotsLoading: true,
        lotsError: '',
        vehicles: [],

        lot: null,
        vehicleId: '',
        startLocal: '',
        duration: 60,

        availability: null,
        availBusy: false,
        availError: '',
        spot: null,

        hold: null,
        holdBusy: false,
        holdError: '',
        remaining: 0,
        holdSeconds: 0,
        timer: null,

        confirmBusy: false,
        confirmError: '',
        done: null,
        qrImage: '',

        paint: carPaint,

        async init() {
            const rounded = new Date(Date.now() + 20 * 60 * 1000);

            rounded.setMinutes(Math.ceil(rounded.getMinutes() / 15) * 15, 0, 0);
            this.startLocal = toLocalInput(rounded);

            try {
                const [lots, vehicles] = await Promise.all([api('GET', '/api/v1/lots'), api('GET', '/api/v1/vehicles')]);

                this.lots = lots.data;
                this.vehicles = vehicles.data;
                this.vehicleId = vehicles.data.length === 1 ? String(vehicles.data[0].id) : '';
            } catch (e) {
                this.lotsError = e.message;
            } finally {
                this.lotsLoading = false;
            }
        },

        destroy() {
            clearInterval(this.timer);
        },

        plate(value) {
            return formatPlate(value);
        },

        when(iso) {
            return dateTime(iso);
        },

        // ---- adım 1: otopark ---------------------------------------------------------------------

        settingsText(lot) {
            const s = lot.reservation_settings;

            if (!s) {
                return '';
            }

            const duration =
                s.mode === 'fixed'
                    ? `Süre seçenekleri: ${s.fixed_durations.join(', ')} dk`
                    : `Süre ${s.min_duration_minutes}–${s.max_duration_minutes} dk`;

            return `${duration} · en fazla ${s.max_advance_days} gün önceden · iptal: başlangıçtan ${s.cancellation_cutoff_minutes} dk öncesine kadar`;
        },

        isOpen(lot) {
            return !lot.working_hours || lot.working_hours.open_now;
        },

        selectLot(lot) {
            this.lot = lot;
            this.availability = null;
            this.spot = null;
            this.availError = '';

            const durations = this.durationOptions();

            this.duration = durations.includes(60) ? 60 : durations[0];
            this.step = 2;
        },

        // ---- adım 2: zaman ve araç ---------------------------------------------------------------

        durationOptions() {
            const s = this.lot?.reservation_settings;

            if (!s) {
                return [60];
            }

            if (s.mode === 'fixed') {
                return s.fixed_durations.length ? s.fixed_durations : [60];
            }

            const choices = [30, 60, 90, 120, 180, 240, 360, 480, 720, 1440].filter(
                (m) => m >= s.min_duration_minutes && m <= s.max_duration_minutes,
            );

            if (!choices.includes(s.min_duration_minutes)) {
                choices.unshift(s.min_duration_minutes);
            }

            return choices;
        },

        durationLabel(minutes) {
            const h = Math.floor(minutes / 60);
            const m = minutes % 60;

            return h > 0 ? `${h} saat${m ? ' ' + m + ' dk' : ''}` : `${m} dakika`;
        },

        startDate() {
            return fromLocalInput(this.startLocal);
        },

        endDate() {
            return new Date(this.startDate().getTime() + Number(this.duration) * 60 * 1000);
        },

        summaryTime() {
            return `${dateTime(this.startDate().toISOString())} – ${clock(this.endDate().toISOString())}`;
        },

        selectedVehicle() {
            return this.vehicles.find((v) => String(v.id) === String(this.vehicleId)) ?? null;
        },

        async checkAvailability() {
            this.availError = '';

            if (!this.vehicleId) {
                this.availError = 'Önce bir araç seçin.';

                return;
            }

            if (!this.startLocal) {
                this.availError = 'Başlangıç zamanını girin.';

                return;
            }

            this.availBusy = true;

            try {
                const query = new URLSearchParams({
                    starts_at: this.startDate().toISOString(),
                    ends_at: this.endDate().toISOString(),
                });

                this.availability = await api('GET', `/api/v1/lots/${this.lot.id}/availability?${query}`);
                this.spot = null;
                this.step = 3;
            } catch (e) {
                this.availError = firstError(e.errors) || e.message;
            } finally {
                this.availBusy = false;
            }
        },

        // ---- adım 3: park planı ------------------------------------------------------------------

        positioned() {
            return (this.availability?.spots ?? []).filter((s) => s.grid_row !== null && s.grid_col !== null);
        },

        unpositioned() {
            return (this.availability?.spots ?? []).filter((s) => s.grid_row === null || s.grid_col === null);
        },

        planStyle() {
            const spots = this.positioned();

            if (!spots.length) {
                return '';
            }

            const cols = spots.map((s) => s.grid_col);
            const width = Math.max(...cols) - Math.min(...cols) + 1;

            return `grid-template-columns: repeat(${width}, minmax(2.75rem, 1fr));`;
        },

        spotStyle(spot) {
            const spots = this.positioned();
            const minRow = Math.min(...spots.map((s) => s.grid_row));
            const minCol = Math.min(...spots.map((s) => s.grid_col));

            return `grid-row: ${spot.grid_row - minRow + 1}; grid-column: ${spot.grid_col - minCol + 1};`;
        },

        spotClass(spot) {
            if (this.spot && this.spot.id === spot.id) {
                return 'is-picked';
            }

            return spot.available ? 'bay-free' : 'bay-out';
        },

        pick(spot) {
            if (spot.available) {
                this.spot = spot;
            }
        },

        // ---- adım 4: kilit ve onay ---------------------------------------------------------------

        async placeHold() {
            this.holdBusy = true;
            this.holdError = '';

            try {
                const res = await api('POST', '/api/v1/reservations/holds', {
                    parking_lot_id: this.lot.id,
                    parking_spot_id: this.spot.id,
                    vehicle_id: Number(this.vehicleId),
                    starts_at: this.startDate().toISOString(),
                    ends_at: this.endDate().toISOString(),
                });

                this.hold = res.data;
                this.confirmError = '';
                this.startTimer();
                this.step = 4;
            } catch (e) {
                this.holdError = firstError(e.errors) || e.message;

                // Yer bu arada alınmış olabilir: planı tazele.
                if (e.status === 409) {
                    await this.checkAvailability();
                }
            } finally {
                this.holdBusy = false;
            }
        },

        startTimer() {
            clearInterval(this.timer);

            const tick = () => {
                this.remaining = Math.max(0, Math.floor((new Date(this.hold.hold_expires_at).getTime() - Date.now()) / 1000));

                if (this.remaining === 0) {
                    clearInterval(this.timer);
                }
            };

            tick();
            this.holdSeconds = this.remaining;
            this.timer = setInterval(tick, 1000);
        },

        /** Yerin ayrıldığı sürenin kalan yüzdesi (süre halkası için). */
        remainingPercent() {
            return this.holdSeconds ? Math.min(100, (this.remaining / this.holdSeconds) * 100) : 0;
        },

        remainingText() {
            const m = Math.floor(this.remaining / 60);
            const s = String(this.remaining % 60).padStart(2, '0');

            return `${m}:${s}`;
        },

        async confirm() {
            this.confirmBusy = true;
            this.confirmError = '';

            try {
                const res = await api('POST', `/api/v1/reservations/${this.hold.id}/confirm`);

                clearInterval(this.timer);

                this.done = res.data;
                this.qrImage = res.data.qr_code ? await qrImage(res.data.qr_code) : '';
                this.step = 5;
            } catch (e) {
                this.confirmError = firstError(e.errors) || e.message;
            } finally {
                this.confirmBusy = false;
            }
        },

        async release() {
            try {
                await api('POST', `/api/v1/reservations/${this.hold.id}/cancel`, {});
            } catch (_) {
                // Süresi dolmuş kilit zaten serbest kalmıştır.
            }

            clearInterval(this.timer);
            this.hold = null;
            this.step = 3;

            await this.checkAvailability();
        },

        back() {
            if (this.step === 4) {
                return this.release();
            }

            this.step = Math.max(1, this.step - 1);
        },
    };
}

/** Teslim yetkililerim. */
export function customerPickups() {
    return {
        rows: [],
        vehicles: [],
        loading: true,
        error: '',
        notice: '',

        formOpen: false,
        form: { name: '', phone: '', relation: '', vehicle_id: '', valid_until: '' },
        errors: {},
        formError: '',
        busy: false,

        removeTarget: null,
        removeBusy: false,
        removeError: '',

        async init() {
            await this.load();
        },

        async load() {
            this.loading = true;
            this.error = '';

            try {
                const [pickups, vehicles] = await Promise.all([api('GET', '/api/v1/authorized-pickups'), api('GET', '/api/v1/vehicles')]);

                this.rows = pickups.data;
                this.vehicles = vehicles.data;
            } catch (e) {
                this.error = e.message;
            } finally {
                this.loading = false;
            }
        },

        err(field) {
            return (this.errors[field] || [])[0] || '';
        },

        plate(value) {
            return formatPlate(value);
        },

        when(iso) {
            return dateTime(iso);
        },

        openForm() {
            this.form = { name: '', phone: '', relation: '', vehicle_id: '', valid_until: '' };
            this.errors = {};
            this.formError = '';
            this.formOpen = true;
        },

        async save() {
            this.busy = true;
            this.errors = {};
            this.formError = '';

            const body = {
                name: this.form.name.trim(),
                phone: this.form.phone.trim() || null,
                relation: this.form.relation.trim() || null,
                vehicle_id: this.form.vehicle_id ? Number(this.form.vehicle_id) : null,
                valid_until: this.form.valid_until ? fromLocalInput(this.form.valid_until).toISOString() : null,
            };

            try {
                await api('POST', '/api/v1/authorized-pickups', body);

                this.notice = 'Teslim yetkilisi eklendi.';
                this.formOpen = false;

                await this.load();
            } catch (e) {
                this.errors = Object.fromEntries(Object.entries(e.errors || {}).map(([k, v]) => [k, v.map(tr)]));
                this.formError = Object.keys(this.errors).length ? '' : e.message;
            } finally {
                this.busy = false;
            }
        },

        askRemove(row) {
            this.removeTarget = row;
            this.removeError = '';
        },

        async remove() {
            this.removeBusy = true;
            this.removeError = '';

            try {
                await api('DELETE', `/api/v1/authorized-pickups/${this.removeTarget.id}`);

                this.notice = 'Teslim yetkilisi kaldırıldı.';
                this.removeTarget = null;

                await this.load();
            } catch (e) {
                this.removeError = e.message;
            } finally {
                this.removeBusy = false;
            }
        },
    };
}
