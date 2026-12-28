import { api } from './api.js';
import { streetPaint } from './car.js';
import { clock, dateTime } from './format.js';

const STATUS = {
    available: {
        label: 'Boş',
        dot: 'bg-emerald-500',
        cell: 'bay-free',
    },
    reserved: {
        label: 'Rezerve',
        dot: 'bg-amber-400',
        cell: 'bay-reserved',
    },
    occupied: {
        label: 'Dolu',
        dot: 'bg-rose-500',
        cell: 'bay-occupied',
    },
    out_of_service: {
        label: 'Hizmet dışı',
        dot: 'bg-slate-400',
        cell: 'bay-out',
    },
};

const ORDER = ['available', 'reserved', 'occupied', 'out_of_service'];

const SUBSCRIPTION = { general: 'Genel kullanım aboneliği', fixed_spot: 'Sabit yer aboneliği' };

/** Otoparklar listesi: kart başına kapasite özeti. */
export function lotsPage(canManage) {
    return {
        canManage,
        lots: [],
        loading: true,
        error: '',
        order: ORDER,

        createOpen: false,
        form: { name: '', address: '' },
        errors: {},
        formError: '',
        saving: false,

        init() {
            this.load();
        },

        async load() {
            this.loading = true;
            this.error = '';

            try {
                const res = await api('GET', '/api/v1/parking-lots');
                const capacities = await Promise.all(
                    res.data.map((lot) => api('GET', `/api/v1/parking-lots/${lot.id}/capacity`).catch(() => null)),
                );

                this.lots = res.data.map((lot, i) => ({ ...lot, capacity: capacities[i] }));
            } catch (e) {
                this.error = e.message;
            } finally {
                this.loading = false;
            }
        },

        label(key) {
            return STATUS[key].label;
        },

        dot(key) {
            return STATUS[key].dot;
        },

        count(lot, key) {
            return lot.capacity ? lot.capacity.counts[key] : 0;
        },

        pct(lot, key) {
            const c = lot.capacity;

            return c && c.total_capacity ? Math.round((c.counts[key] / c.total_capacity) * 100) : 0;
        },

        /** Karttaki kutular: her kutu bir park yeri; 120'den büyük otoparkta oranlanır. */
        paint: streetPaint,

        cells(lot) {
            const total = lot.capacity?.total_capacity ?? 0;
            const scale = total > 120 ? 120 / total : 1;

            return ['occupied', 'reserved', 'available', 'out_of_service'].flatMap((key) =>
                Array(Math.round(this.count(lot, key) * scale)).fill(key),
            );
        },

        rate(lot) {
            const c = lot.capacity;

            if (!c || !c.usable_capacity) {
                return 0;
            }

            return Math.round(((c.counts.occupied + c.counts.reserved) / c.usable_capacity) * 100);
        },

        modeLabel(lot) {
            return lot.reservation_settings.mode === 'fixed' ? 'Sabit süreli rezervasyon' : 'Esnek süreli rezervasyon';
        },

        subLabel(lot) {
            return SUBSCRIPTION[lot.subscription_model] ?? 'Abonelik satılmıyor';
        },

        err(field) {
            return (this.errors[field] || [])[0] || '';
        },

        openCreate() {
            this.form = { name: '', address: '' };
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
                const res = await api('POST', '/api/v1/parking-lots', {
                    name: this.form.name,
                    address: this.form.address || null,
                });

                window.location.href = `/parking-lots/${res.data.id}`;
            } catch (e) {
                this.errors = e.errors || {};
                this.formError = Object.keys(this.errors).length ? '' : e.message;
                this.saving = false;
            }
        },
    };
}

/** Otopark ayrıntısı: park yeri planı ve ayarlar. */
export function lotDetail(lotId, canEdit, canManage) {
    return {
        lotId,
        canEdit,
        canManage,
        tab: 'plan',
        order: ORDER,

        lot: null,
        capacity: null,
        spots: [],
        loading: true,
        error: '',

        selectedId: null,
        panelError: '',
        busyPanel: false,

        addOpen: false,
        add: { code: '', grid_row: '', grid_col: '' },
        addErrors: {},
        addFail: '',
        addBusy: false,

        bulkOpen: false,
        bulk: { prefix: '', from: 1, to: 10, pad: 2, grid_row: '' },
        bulkErrors: {},
        bulkFail: '',
        bulkBusy: false,

        editOpen: false,
        edit: { code: '', grid_row: '', grid_col: '' },
        editErrors: {},
        editFail: '',
        editBusy: false,

        removeOpen: false,
        removeBusy: false,
        removeError: '',

        conflict: null,

        formsReady: false,
        general: { name: '', address: '', status: 'active' },
        rules: { mode: 'flexible', min: 30, max: 1440, fixed: '', grace: 15, cutoff: 60, advance: 30 },
        walkIn: true,
        subModel: '',
        busy: {},
        ok: {},
        fail: {},
        fieldErrors: {},

        init() {
            this.load();
        },

        async load(keep = false) {
            if (!keep) {
                this.loading = true;
            }

            this.error = '';

            try {
                const res = await api('GET', `/api/v1/parking-lots/${this.lotId}/plan`);

                this.lot = res.lot;
                this.capacity = res.capacity;
                this.spots = res.spots;
                this.canEdit = res.can_edit;
                this.canManage = res.can_manage;

                if (!this.formsReady) {
                    this.fillSettings();
                }

                if (this.selectedId && !this.spots.some((spot) => spot.id === this.selectedId)) {
                    this.selectedId = null;
                }
            } catch (e) {
                this.error = e.message;
            } finally {
                this.loading = false;
            }
        },

        // ---- plan ----------------------------------------------------------------------------

        label(key) {
            return STATUS[key]?.label ?? key;
        },

        dot(key) {
            return STATUS[key]?.dot ?? 'bg-slate-400';
        },

        get selected() {
            return this.spots.find((spot) => spot.id === this.selectedId) || null;
        },

        get placed() {
            return this.spots.filter((spot) => spot.grid_row && spot.grid_col);
        },

        get unplaced() {
            return this.spots.filter((spot) => !(spot.grid_row && spot.grid_col));
        },

        get rowCount() {
            const max = Math.max(0, ...this.placed.map((spot) => spot.grid_row));

            return max + (this.canEdit ? 1 : 0);
        },

        get colCount() {
            const max = Math.max(0, ...this.placed.map((spot) => spot.grid_col));

            return max + (this.canEdit ? 1 : 0);
        },

        get cells() {
            const map = new Map(this.placed.map((spot) => [`${spot.grid_row}:${spot.grid_col}`, spot]));
            const out = [];

            for (let r = 1; r <= this.rowCount; r++) {
                for (let c = 1; c <= this.colCount; c++) {
                    out.push({ key: `${r}:${c}`, row: r, col: c, spot: map.get(`${r}:${c}`) || null });
                }
            }

            return out;
        },

        cellClass(cell) {
            if (!cell.spot) {
                return this.canEdit
                    ? 'bay-add'
                    : 'invisible';
            }

            return this.spotClass(cell.spot);
        },

        spotClass(spot) {
            const base = STATUS[spot.display_status]?.cell ?? STATUS.available.cell;
            const ring =
                spot.id === this.selectedId
                    ? ' is-selected'
                    : '';

            return base + ring;
        },

        onCell(cell) {
            if (cell.spot) {
                this.select(cell.spot);
            } else if (this.canEdit) {
                this.openAdd(cell.row, cell.col);
            }
        },

        select(spot) {
            this.selectedId = spot.id;
            this.panelError = '';
        },

        entry(iso) {
            return dateTime(iso);
        },

        clock(iso) {
            return clock(iso);
        },

        // ---- park yeri işlemleri ---------------------------------------------------------------

        spotUrl(id) {
            return `/api/v1/parking-lots/${this.lotId}/spots/${id}`;
        },

        async setStatus(to, acknowledge = false) {
            const spot = this.selected;

            this.busyPanel = true;
            this.panelError = '';

            try {
                const payload = { status: to };

                if (acknowledge) {
                    payload.acknowledge_conflicts = true;
                }

                await api('PATCH', this.spotUrl(spot.id), payload);

                this.conflict = null;
                await this.load(true);
            } catch (e) {
                if (e.status === 409 && e.data?.code === 'spot_has_reservations') {
                    this.conflict = { spot, count: e.data.affected_count, items: e.data.affected_reservations || [] };
                } else {
                    this.panelError = e.message;
                }
            } finally {
                this.busyPanel = false;
            }
        },

        suggestCode(row, col) {
            const inRow = this.placed
                .filter((spot) => spot.grid_row === Number(row))
                .sort((a, b) => a.grid_col - b.grid_col);
            const left = [...inRow].reverse().find((spot) => spot.grid_col < Number(col)) ?? inRow[inRow.length - 1];
            const match = left ? /^([A-Z-]*?)(\d+)$/.exec(left.code) : null;

            return match ? match[1] + String(Number(match[2]) + 1).padStart(match[2].length, '0') : '';
        },

        openAdd(row = '', col = '') {
            this.add = { code: row && col ? this.suggestCode(row, col) : '', grid_row: row, grid_col: col };
            this.addErrors = {};
            this.addFail = '';
            this.addOpen = true;
            this.$nextTick(() => this.$refs.addCode?.focus());
        },

        async saveAdd() {
            this.addBusy = true;
            this.addErrors = {};
            this.addFail = '';

            const payload = { code: this.add.code };

            if (this.add.grid_row !== '' || this.add.grid_col !== '') {
                payload.grid_row = this.add.grid_row === '' ? null : Number(this.add.grid_row);
                payload.grid_col = this.add.grid_col === '' ? null : Number(this.add.grid_col);
            }

            try {
                await api('POST', `/api/v1/parking-lots/${this.lotId}/spots`, payload);

                this.addOpen = false;
                await this.load(true);
            } catch (e) {
                this.addErrors = e.errors || {};
                this.addFail = Object.keys(this.addErrors).length ? '' : e.message;
            } finally {
                this.addBusy = false;
            }
        },

        openBulk() {
            this.bulk = { prefix: '', from: 1, to: 10, pad: 2, grid_row: '' };
            this.bulkErrors = {};
            this.bulkFail = '';
            this.bulkOpen = true;
            this.$nextTick(() => this.$refs.bulkPrefix?.focus());
        },

        async saveBulk() {
            this.bulkBusy = true;
            this.bulkErrors = {};
            this.bulkFail = '';

            const payload = {
                prefix: this.bulk.prefix,
                from: Number(this.bulk.from),
                to: Number(this.bulk.to),
                pad: Number(this.bulk.pad),
            };

            if (this.bulk.grid_row !== '') {
                payload.grid_row = Number(this.bulk.grid_row);
            }

            try {
                await api('POST', `/api/v1/parking-lots/${this.lotId}/spots/bulk`, payload);

                this.bulkOpen = false;
                await this.load(true);
            } catch (e) {
                this.bulkErrors = e.errors || {};
                this.bulkFail = Object.keys(this.bulkErrors).length ? '' : e.message;
            } finally {
                this.bulkBusy = false;
            }
        },

        openEdit() {
            const spot = this.selected;

            this.edit = { code: spot.code, grid_row: spot.grid_row ?? '', grid_col: spot.grid_col ?? '' };
            this.editErrors = {};
            this.editFail = '';
            this.editOpen = true;
        },

        async saveEdit() {
            this.editBusy = true;
            this.editErrors = {};
            this.editFail = '';

            try {
                await api('PATCH', this.spotUrl(this.selectedId), {
                    code: this.edit.code,
                    grid_row: this.edit.grid_row === '' ? null : Number(this.edit.grid_row),
                    grid_col: this.edit.grid_col === '' ? null : Number(this.edit.grid_col),
                });

                this.editOpen = false;
                await this.load(true);
            } catch (e) {
                this.editErrors = e.errors || {};
                this.editFail = Object.keys(this.editErrors).length ? '' : e.message;
            } finally {
                this.editBusy = false;
            }
        },

        /** Dolu, rezerve veya aboneye ayrılmış olmayan yer. */
        isFree(spot) {
            return ['available', 'out_of_service'].includes(spot.status) && spot.display_status !== 'reserved' && !spot.vehicle;
        },

        canRemove(spot) {
            return this.isFree(spot) && !spot.has_history;
        },

        async remove() {
            this.removeBusy = true;
            this.removeError = '';

            try {
                await api('DELETE', this.spotUrl(this.selectedId));

                this.removeOpen = false;
                this.selectedId = null;
                await this.load(true);
            } catch (e) {
                this.removeError = e.message;
            } finally {
                this.removeBusy = false;
            }
        },

        // ---- ayarlar -------------------------------------------------------------------------

        fillSettings() {
            const l = this.lot;
            const r = l.reservation_settings;

            this.general = { name: l.name, address: l.address || '', status: l.status };
            this.rules = {
                mode: r.mode,
                min: r.min_duration_minutes,
                max: r.max_duration_minutes,
                fixed: (r.fixed_durations || []).join(', '),
                grace: r.grace_minutes,
                cutoff: r.cancellation_cutoff_minutes,
                advance: r.max_advance_days,
            };
            this.walkIn = !!l.allow_walk_ins;
            this.subModel = l.subscription_model || '';
            this.formsReady = true;
        },

        fe(section, field) {
            return (this.fieldErrors[section]?.[field] || [])[0] || '';
        },

        feAny(section, prefix) {
            const errors = this.fieldErrors[section] || {};
            const key = Object.keys(errors).find((name) => name === prefix || name.startsWith(`${prefix}.`));

            return key ? errors[key][0] : '';
        },

        async send(section, method, url, payload) {
            this.busy[section] = true;
            this.ok[section] = '';
            this.fail[section] = '';
            this.fieldErrors[section] = {};

            try {
                const res = await api(method, url, payload);

                this.lot = res.data;
                this.fillSettings();
                this.ok[section] = 'Kaydedildi.';
                setTimeout(() => (this.ok[section] = ''), 3000);
            } catch (e) {
                this.fieldErrors[section] = e.errors || {};
                this.fail[section] = Object.keys(e.errors || {}).length ? '' : e.message;
            } finally {
                this.busy[section] = false;
            }
        },

        saveGeneral() {
            return this.send('general', 'PATCH', `/api/v1/parking-lots/${this.lotId}`, {
                name: this.general.name,
                address: this.general.address || null,
                status: this.general.status,
            });
        },

        saveRules() {
            const r = this.rules;
            const payload = {
                reservation_mode: r.mode,
                min_duration_minutes: Number(r.min),
                max_duration_minutes: Number(r.max),
                grace_minutes: Number(r.grace),
                cancellation_cutoff_minutes: Number(r.cutoff),
                max_advance_days: Number(r.advance),
            };

            const durations = String(r.fixed)
                .split(',')
                .map((part) => parseInt(part.trim(), 10))
                .filter((n) => !Number.isNaN(n));

            if (durations.length) {
                payload.fixed_durations = durations;
            }

            return this.send('rules', 'PATCH', `/api/v1/parking-lots/${this.lotId}/reservation-settings`, payload);
        },

        saveWalkIn() {
            return this.send('walkIn', 'PATCH', `/api/v1/parking-lots/${this.lotId}/walk-in-settings`, {
                allow_walk_ins: this.walkIn,
            });
        },

        saveSubscription() {
            return this.send('subscription', 'PATCH', `/api/v1/parking-lots/${this.lotId}/subscription-settings`, {
                subscription_model: this.subModel || null,
            });
        },
    };
}
