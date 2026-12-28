import { api } from './api.js';
import { entryKind, readyReservation } from './entry-flow.js';
import { clock, dateTime, formatPlate, istDate } from './format.js';
import { compose, lotPicker, qs } from './lib.js';
import { isPlate, plateHint, readPlate } from './plate.js';

const METHOD = { cash: 'Nakit', card: 'Kart' };

const freshExit = () => ({
    open: false,
    session: null,
    loading: false,
    busy: false,
    error: '',
    method: 'cash',
    pending: false,
    cancelOpen: false,
    cancelReason: '',
});

export const freshEntry = () => ({ plate: '', code: '', spotId: '', waive: false, disowned: false });

/** Arac giris-cikis kapisi: yeni giris, iceridekiler, ucret kilitleme, odeme kaydi ve cikis. */
export function gatePage(perms) {
    return compose(lotPicker(), {
        perms,
        now: Date.now(),
        tab: 'inside',
        notice: '',

        sessions: [],
        meta: { current_page: 1, last_page: 1, total: 0 },
        loading: false,
        error: '',
        plateFilter: '',

        entry: freshEntry(),
        arrivals: [],
        entryErrors: {},
        entryError: '',
        entryBusy: false,
        spots: [],
        allowWalkIns: true,
        lookup: null,
        lookupBusy: false,
        lookupTimer: null,
        plateNote: '',
        lookupError: '',

        exit: freshExit(),

        init() {
            setInterval(() => (this.now = Date.now()), 30000);
            this.loadLots();
        },

        async onLotChange() {
            this.entry = freshEntry();
            this.lookup = null;
            this.notice = '';

            await Promise.all([this.loadSessions(1), this.loadSpots(), this.loadArrivals()]);
        },

        normalize(value) {
            return String(value || '')
                .toUpperCase()
                .replace(/[\s-]+/g, '');
        },

        // ---- listeler ------------------------------------------------------------------------

        async loadSessions(page = 1) {
            this.loading = true;
            this.error = '';

            try {
                const res = await api(
                    'GET',
                    this.lotUrl('/sessions') +
                        qs({
                            page,
                            per_page: this.tab === 'inside' ? '' : 10,
                            status: this.tab === 'inside' ? 'active' : 'completed',
                            plate: this.normalize(this.plateFilter),
                        }),
                );

                this.sessions = res.data;
                this.meta = res.meta;
            } catch (e) {
                this.error = (e.errors?.plate || [])[0] || e.message;
            } finally {
                this.loading = false;
            }
        },

        async setTab(tab) {
            this.tab = tab;

            await this.loadSessions(1);
        },

        async loadSpots() {
            if (!this.perms.entry) {
                return;
            }

            try {
                const res = await api('GET', this.lotUrl('/walk-in/spots') + qs({ subscriber: 1 }));

                this.spots = res.spots;
                this.allowWalkIns = res.allow_walk_ins;
            } catch (e) {
                this.spots = [];
            }
        },

        // ---- yeni giriş ----------------------------------------------------------------------

        /** Plaka yazıldıkça biçimlenir; geçerli plaka oluşunca sorgu kendiliğinden yapılır. */
        typePlate(event) {
            const el = event.target;
            const hint = plateHint(el.value);

            if (el.selectionStart === el.value.length) {
                el.value = readPlate(el.value).text;
            }

            this.plateNote = hint;

            this.entry = { ...freshEntry(), plate: el.value };
            this.lookup = null;
            this.lookupError = '';
            this.entryErrors = {};
            this.entryError = '';
            clearTimeout(this.lookupTimer);

            if (isPlate(el.value)) {
                this.lookupTimer = setTimeout(() => this.doLookup(), 500);
            }
        },

        pickPlate(plate) {
            this.entry = { ...freshEntry(), plate: formatPlate(plate) };

            return this.doLookup();
        },

        async doLookup() {
            const plate = this.normalize(this.entry.plate);

            clearTimeout(this.lookupTimer);
            this.lookup = null;
            this.lookupError = '';
            this.plateNote = '';

            if (!isPlate(plate)) {
                this.lookupError = plateHint(plate) || 'Önce plakayı girin.';

                return;
            }

            this.lookupBusy = true;

            try {
                const [reservations, subscription, blocked, inside, last] = await Promise.all([
                    api('GET', this.lotUrl('/reservations/lookup') + qs({ plate })),
                    api('GET', this.lotUrl('/subscriptions/lookup') + qs({ plate })),
                    api('GET', this.lotUrl('/blocked-plates/lookup') + qs({ plate })),
                    api('GET', this.lotUrl('/sessions') + qs({ plate, status: 'active' })),
                    api('GET', this.lotUrl('/sessions') + qs({ plate, status: 'completed' })),
                    this.loadSpots(),
                ]);

                // Bu sırada plaka değiştiyse eski yanıt yok sayılır.
                if (plate !== this.normalize(this.entry.plate)) {
                    return;
                }

                this.now = Date.now();
                this.lookup = {
                    plate,
                    reservations: reservations.data,
                    subscription: subscription.data,
                    blocked: blocked.data,
                    inside: inside.data[0] ?? null,
                    last: last.data[0] ?? null,
                };

                if (this.needsSpot()) {
                    this.entry.spotId = this.spots[0]?.id ?? '';
                }
            } catch (e) {
                this.lookupError = (e.errors?.plate || [])[0] || e.message;
            } finally {
                this.lookupBusy = false;
            }
        },

        kind() {
            return entryKind(this.lookup, this.allowWalkIns, this.now, this.entry.disowned);
        },

        ready() {
            return readyReservation(this.lookup?.reservations, this.now);
        },

        /** Saati henüz gelmemiş rezervasyon: bilgi olarak gösterilir, girişi engellemez. */
        laterReservation() {
            return (this.lookup?.reservations ?? []).find((r) => r.entry_from && Date.parse(r.entry_from) > this.now) ?? null;
        },

        /** Rezervasyon bu kişinin değil (veya vazgeçildi): tür yeniden belirlenir, boş yer önerilir. */
        disown(value) {
            this.entry.disowned = value;

            // Rezervasyon sahibinin adı ve telefonu gelen kişiye yazılmasın.
            if (value) Object.assign(this.entryExtra, { dropName: '', dropPhone: '' });

            this.entry.spotId = value && this.needsSpot() ? (this.spots[0]?.id ?? '') : '';
        },

        needsSpot() {
            return ['general', 'walkin'].includes(this.kind());
        },

        canEnter() {
            return ['reservation', 'fixed', 'general', 'walkin'].includes(this.kind());
        },

        clearEntry() {
            this.entry = freshEntry();
            this.lookup = null;
            this.lookupError = '';
            this.plateNote = '';
            this.entryErrors = {};
            this.entryError = '';
            this.$nextTick(() => this.$root.querySelector('#e-plate')?.focus());
        },

        async loadArrivals() {
            if (!this.perms.entry) {
                return;
            }

            try {
                const today = istDate();
                const res = await api('GET', this.lotUrl('/reservations') + qs({ status: 'confirmed', date_from: today, date_to: today }));

                this.arrivals = res.data.reverse();
            } catch (_) {
                this.arrivals = [];
            }
        },

        fieldError(name) {
            return (this.entryErrors[name] || [])[0] || '';
        },

        // ---- görünüm yardımcıları --------------------------------------------------------------

        elapsed(iso) {
            const minutes = Math.max(0, Math.floor((this.now - Date.parse(iso)) / 60000));
            const hours = Math.floor(minutes / 60);

            if (hours >= 24) {
                return `${Math.floor(hours / 24)} gün ${hours % 24} sa`;
            }

            return hours > 0 ? `${hours} sa ${minutes % 60} dk` : `${minutes} dk`;
        },

        /** 24 saatten uzun süredir içeride. */
        longStay(session) {
            return this.now - Date.parse(session.entry_at) > 86400000;
        },

        source(session) {
            if (session.subscription_id) {
                return { label: 'Abonelik', cls: 'badge-blue' };
            }

            if (session.reservation_id) {
                return { label: 'Rezervasyon', cls: 'badge-green' };
            }

            return { label: 'Rezervasyonsuz', cls: 'badge-gray' };
        },

        when(iso) {
            return dateTime(iso);
        },

        time(iso) {
            return clock(iso);
        },

        plate(value) {
            return formatPlate(value);
        },

        methodLabel(method) {
            return METHOD[method] ?? method;
        },

        canAct(session) {
            return this.perms.entry || (this.perms.pay && session.checkout && session.checkout.valid);
        },

        // ---- çıkış ve ödeme --------------------------------------------------------------------

        async openExit(session) {
            this.exit = { ...freshExit(), open: true, session };
            this.now = Date.now();

            if (this.perms.entry) {
                await this.calc();
            }
        },

        closeExit() {
            this.exit = freshExit();
        },

        async calc() {
            this.exit.loading = true;
            this.exit.error = '';

            try {
                const res = await api('POST', this.lotUrl(`/sessions/${this.exit.session.id}/checkout`));

                this.exit.session = res.data;
                this.now = Date.now();
            } catch (e) {
                this.exit.error = e.message;
            } finally {
                this.exit.loading = false;
            }
        },

        async refreshExit() {
            const res = await api('GET', this.lotUrl(`/sessions/${this.exit.session.id}`));

            this.exit.session = res.data;
            this.now = Date.now();
        },

        fee() {
            return this.exit.session?.checkout?.fee_kurus ?? null;
        },

        feeText() {
            return this.exit.session?.checkout?.formatted ?? '';
        },

        quoteLeft() {
            const checkout = this.exit.session?.checkout;

            if (!checkout) {
                return 0;
            }

            return Math.max(0, Math.ceil((Date.parse(checkout.expires_at) - this.now) / 60000));
        },

        payment() {
            return this.exit.session?.payment ?? null;
        },

        canComplete() {
            if (!this.perms.entry) {
                return false;
            }

            return this.fee() === 0 || this.payment()?.status === 'paid';
        },

        async savePayment() {
            this.exit.busy = true;
            this.exit.error = '';

            try {
                await api('POST', this.lotUrl(`/sessions/${this.exit.session.id}/payments`), {
                    method: this.exit.method,
                    status: this.exit.pending ? 'pending' : 'paid',
                });

                await this.refreshExit();
            } catch (e) {
                this.exit.error = e.message;
            } finally {
                this.exit.busy = false;
            }
        },

        async markPaid() {
            this.exit.busy = true;
            this.exit.error = '';

            try {
                await api('POST', this.lotUrl(`/payments/${this.payment().id}/mark-paid`));
                await this.refreshExit();
            } catch (e) {
                this.exit.error = e.message;
            } finally {
                this.exit.busy = false;
            }
        },

        async cancelPayment() {
            if (!this.exit.cancelReason.trim()) {
                this.exit.error = 'İptal gerekçesi zorunludur.';

                return;
            }

            this.exit.busy = true;
            this.exit.error = '';

            try {
                await api('POST', this.lotUrl(`/payments/${this.payment().id}/cancel`), {
                    reason: this.exit.cancelReason.trim(),
                });

                this.exit.cancelOpen = false;
                this.exit.cancelReason = '';
                await this.refreshExit();
            } catch (e) {
                this.exit.error = (e.errors?.reason || [])[0] || e.message;
            } finally {
                this.exit.busy = false;
            }
        },

        async completeExit() {
            this.exit.busy = true;
            this.exit.error = '';

            const label = this.exit.session.plate_formatted;

            try {
                await api('POST', this.lotUrl(`/sessions/${this.exit.session.id}/exit`));

                this.closeExit();
                this.notice = `${label} çıkışı tamamlandı.`;

                await Promise.all([this.loadSessions(1), this.loadSpots()]);
            } catch (e) {
                this.exit.error = e.message;
                this.exit.busy = false;
            }
        },
    });
}
