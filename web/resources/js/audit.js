import { api } from './api.js';
import { dateTime } from './format.js';
import { qs } from './lib.js';

const LABELS = {
    'auth.login': 'Giriş yapıldı',
    'auth.logout': 'Çıkış yapıldı',
    'auth.mfa_enabled': 'İki aşamalı doğrulama etkinleştirildi',
    'auth.mfa_failed': 'Hatalı doğrulama kodu girildi',
    'auth.recovery_codes_regenerated': 'Kurtarma kodları yenilendi',
    'account.password_changed': 'Parola değiştirildi',
    'user.two_factor_reset': 'İki aşamalı doğrulama sıfırlandı',
    'user.activation_reissued': 'Aktivasyon kodu yenilendi',
    'reservation.confirmed': 'Rezervasyon onaylandı',
    'reservation.cancelled': 'Rezervasyon iptal edildi (müşteri)',
    'reservation.cancelled_by_business': 'Rezervasyon iptal edildi (işletme)',
    'reservation.extended': 'Rezervasyon uzatıldı',
    'reservation.extension_rejected': 'Uzatma talebi reddedildi',
    'subscription.created': 'Abonelik satıldı',
    'subscription.cancelled': 'Abonelik iptal edildi',
    'subscription.refund_completed': 'Abonelik iadesi yapıldı',
    'session.corrected': 'Park işlemi düzeltildi',
    'parking_lot.working_hours_updated': 'Çalışma saatleri güncellendi',
    'parking_lot.refund_settings_updated': 'İade kuralı güncellendi',
    'account.activated': 'Hesap etkinleştirildi',
    'account.deleted': 'Hesap silindi',
    'account.email_verified': 'E-posta doğrulandı',
    'account.notification_preferences_updated': 'Bildirim tercihleri güncellendi',
    'account.password_reset': 'Parola sıfırlandı',
    'account.profile_updated': 'Profil güncellendi',
    'account.session_revoked': 'Bir oturum kapatıldı',
    'account.sessions_revoked': 'Diğer oturumlar kapatıldı',
    'business.created': 'İşletme oluşturuldu',
    'business.registered': 'İşletme başvurusu alındı',
    'business.phone_verified': 'Firma telefonu doğrulandı',
    'business.phone_unverified': 'Firma telefonu doğrulaması kaldırıldı',
    'business.status_changed': 'İşletme durumu değiştirildi',
    'customer.registered': 'Müşteri kaydoldu',
    'demo.revenue_seeded': 'Demo gelir verisi eklendi',
    'feedback.created': 'Geri bildirim gönderildi',
    'feedback.replied': 'Geri bildirime yanıt verildi',
    'feedback.updated': 'Geri bildirim güncellendi',
    'campaign.created': 'Kampanya oluşturuldu',
    'campaign.updated': 'Kampanya güncellendi',
    'campaign.paused': 'Kampanya durduruldu',
    'campaign.resumed': 'Kampanya yeniden başlatıldı',
    'campaign.deleted': 'Kampanya silindi',
    'blocked_plate.created': 'Plaka istenmeyenler listesine eklendi',
    'blocked_plate.deleted': 'Plaka istenmeyenler listesinden çıkarıldı',
    'blocked_plate.seen': 'İstenmeyen plaka kapıya geldi',
    'lot_closure.created': 'Geçici kapanış oluşturuldu',
    'lot_closure.cancelled': 'Geçici kapanış iptal edildi',
    'parking_lot.created': 'Otopark oluşturuldu',
    'parking_lot.updated': 'Otopark bilgileri güncellendi',
    'parking_lot.handover_settings_updated': 'Teslim güvenliği güncellendi',
    'parking_lot.reservation_settings_updated': 'Rezervasyon kuralları güncellendi',
    'parking_lot.subscription_model_changed': 'Abonelik modeli değiştirildi',
    'parking_lot.walk_in_setting_changed': 'Rezervasyonsuz giriş ayarı değiştirildi',
    'parking_spot.created': 'Park yeri eklendi',
    'parking_spot.bulk_created': 'Toplu park yeri eklendi',
    'parking_spot.updated': 'Park yeri güncellendi',
    'parking_spot.deleted': 'Park yeri silindi',
    'parking_spot.status_changed': 'Park yeri durumu değiştirildi',
    'spots.imported': 'Park yerleri CSV ile yüklendi',
    'payment.created': 'Ödeme kaydı oluşturuldu',
    'payment.paid': 'Ödeme alındı',
    'payment.updated': 'Ödeme kaydı güncellendi',
    'payment.cancelled': 'Ödeme kaydı iptal edildi',
    'pickup.authorized': 'Teslim yetkilisi eklendi',
    'pickup.revoked': 'Teslim yetkilisi kaldırıldı',
    'report.exported': 'Rapor dışa aktarıldı',
    'reservation.no_show': 'Müşteri gelmedi',
    'session.entry': 'Araç girişi yapıldı',
    'reservation.disowned_at_gate': 'Plakadaki rezervasyon gelen kişiye ait değildi, araç rezervasyonsuz alındı',
    'session.entry_without_qr': 'Rezervasyonlu araç QR okutulmadan alındı',
    'session.checkout': 'Çıkış ücreti hesaplandı',
    'session.exit': 'Araç çıkışı yapıldı',
    'session.handover_authorized': 'Araç yetkili kişiye teslim edildi',
    'session.handover_exception': 'Kodsuz teslim yapıldı',
    'staff.created': 'Personel eklendi',
    'staff.updated': 'Personel güncellendi',
    'staff.activation_reissued': 'Personel aktivasyon kodu yenilendi',
    'system_log.viewed': 'Sistem günlüğü görüntülendi',
    'tariff.created': 'Yeni tarife eklendi',
    'vehicle.created': 'Araç eklendi',
    'vehicle.deleted': 'Araç silindi',
};

const PREFIXES = {
    auth: 'Giriş',
    account: 'Hesap',
    user: 'Kullanıcı',
    staff: 'Personel',
    business: 'İşletme',
    parking_lot: 'Otopark',
    spot: 'Park yeri',
    parking_spot: 'Park yeri',
    tariff: 'Tarife',
    campaign: 'Kampanya',
    blocked_plate: 'İstenmeyen plaka',
    closure: 'Kapanış',
    reservation: 'Rezervasyon',
    subscription: 'Abonelik',
    session: 'Park işlemi',
    payment: 'Ödeme',
    report: 'Rapor',
    vehicle: 'Araç',
};

const SUBJECTS = {
    BlockedPlate: 'İstenmeyen plaka',
    Reservation: 'Rezervasyon',
    ParkingSession: 'Park işlemi',
    Payment: 'Ödeme',
    Subscription: 'Abonelik',
    ParkingLot: 'Otopark',
    ParkingSpot: 'Park yeri',
    User: 'Kullanıcı',
    Business: 'İşletme',
    Tariff: 'Tarife',
    Campaign: 'Kampanya',
    LotClosure: 'Kapanış',
    Vehicle: 'Araç',
};

/** Denetim kayıtları (yalnızca işletme yöneticisi): filtreler, sayfalama ve ayrıntı. */
export function auditPage() {
    return {
        filters: { action: '', user_id: '', from: '', to: '' },
        options: { actions: [], users: [] },
        rows: [],
        meta: { current_page: 1, last_page: 1, total: 0 },
        loading: true,
        error: '',
        open: null,

        async init() {
            try {
                this.options = await api('GET', '/api/v1/audit-logs/filters');
            } catch (e) {
                this.error = e.message;
            }

            await this.load(1);
        },

        async load(page = 1) {
            this.loading = true;
            this.error = '';
            this.open = null;

            try {
                const res = await api(
                    'GET',
                    '/api/v1/audit-logs' +
                        qs({
                            page,
                            action: this.filters.action,
                            user_id: this.filters.user_id,
                            date_from: this.filters.from,
                            date_to: this.filters.to,
                        }),
                );

                this.rows = res.data;
                this.meta = res.meta;
            } catch (e) {
                this.error = (e.errors?.date_to || e.errors?.date_from || [])[0] || e.message;
            } finally {
                this.loading = false;
            }
        },

        clear() {
            this.filters = { action: '', user_id: '', from: '', to: '' };

            return this.load(1);
        },

        label(action) {
            if (LABELS[action]) {
                return LABELS[action];
            }

            const [prefix, ...rest] = action.split('.');

            return `${PREFIXES[prefix] ?? prefix} · ${rest.join(' ').replaceAll('_', ' ')}`;
        },

        subject(row) {
            return row.subject ? `${SUBJECTS[row.subject.type] ?? row.subject.type} #${row.subject.id}` : '—';
        },

        when(iso) {
            return dateTime(iso);
        },

        toggle(row) {
            this.open = this.open === row.id ? null : row.id;
        },

        hasDetails(row) {
            return row.metadata && Object.keys(row.metadata).length > 0;
        },

        details(row) {
            return Object.entries(row.metadata || {}).map(([key, value]) => [
                key,
                value !== null && typeof value === 'object' ? JSON.stringify(value) : String(value),
            ]);
        },
    };
}
