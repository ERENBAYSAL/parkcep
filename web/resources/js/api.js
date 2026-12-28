export class ApiError extends Error {
    constructor(status, message, errors = {}, data = null) {
        super(message);
        this.status = status;
        this.errors = errors;
        this.data = data;
    }
}

// API mesajları sunucuda ASCII yazıldığı için bilinen mesajlar burada Türkçe karakterli hâline çevrilir.
const MESSAGES = {
    'Aktivasyon kodu gecersiz veya suresi dolmus.': 'Aktivasyon kodu geçersiz veya süresi dolmuş.',
    'Hesap aktive edildi. Simdi giris yapabilirsiniz.': 'Hesap aktive edildi. Şimdi giriş yapabilirsiniz.',
    'E-posta adresi kayitliysa parola sifirlama baglantisi gonderildi.':
        'E-posta adresi kayıtlıysa parola sıfırlama bağlantısı gönderildi.',
    'Sifirlama baglantisi gecersiz veya suresi dolmus.': 'Sıfırlama bağlantısı geçersiz veya süresi dolmuş.',
    'Parola guncellendi. Yeni parolanizla giris yapabilirsiniz.':
        'Parola güncellendi. Yeni parolanızla giriş yapabilirsiniz.',
    'Dogrulama baglantisi gecersiz veya suresi dolmus.': 'Doğrulama bağlantısı geçersiz veya süresi dolmuş.',
    'E-posta adresi dogrulandi.': 'E-posta adresi doğrulandı.',
    'Hesap devre disi.': 'Hesap devre dışı.',
    'Isletme hesabi devre disi.': 'İşletme hesabı devre dışı.',
    'Bu islem icin yetkiniz yok.': 'Bu işlem için yetkiniz yok.',
    'Bu otoparka erisim yetkiniz yok.': 'Bu otoparka erişim yetkiniz yok.',
    'Park yeri duzenleme yetkiniz yok.': 'Park yeri düzenleme yetkiniz yok.',
    'Park yeri su an rezerve veya dolu oldugu icin durumu elle degistirilemez.':
        'Park yeri şu an rezerve veya dolu olduğu için durumu elle değiştirilemez.',
    'Rezerve veya dolu park yeri silinemez.': 'Rezerve veya dolu park yeri silinemez.',
    'Gecmisi olan park yeri silinemez; hizmet disi birakin.': 'Geçmişi olan park yeri silinemez; hizmet dışı bırakın.',
    'Bitmemis abonelikler varken abonelik modeli degistirilemez. Once abonelikleri iptal edin veya bitmelerini bekleyin.':
        'Bitmemiş abonelikler varken abonelik modeli değiştirilemez. Önce abonelikleri iptal edin veya bitmelerini bekleyin.',
    'Hesap zaten aktive edilmis.': 'Hesap zaten aktive edilmiş.',
    'Rapor bulunamadi.': 'Rapor bulunamadı.',
    'Bu raporu goruntuleme yetkiniz yok.': 'Bu raporu görüntüleme yetkiniz yok.',
};

// Hata kodu -> Türkçe mesaj (kod varsa sunucudaki ASCII mesajın yerine bu gösterilir).
const CODE_TEXT = {
    // QR ve giriş
    invalid_code: 'QR kod geçersiz veya tanınmıyor.',
    cancelled: 'Rezervasyon iptal edilmiş.',
    used: 'QR kod daha önce kullanılmış.',
    too_early: 'Giriş için henüz erken. Rezervasyon saatinden en fazla 15 dakika önce girilebilir.',
    expired: 'Rezervasyonun giriş süresi dolmuş.',
    wrong_lot: 'Bu rezervasyon başka bir otoparka ait.',
    plate_mismatch: 'Plaka rezervasyondaki plakayla uyuşmuyor. Giriş yapılmamalı.',
    tariff_missing: 'Bu otopark için tarife tanımlı değil. Önce Tarifeler sayfasından tarife ekleyin.',
    lot_inactive: 'Otopark aktif değil.',
    lot_closed: 'Otopark şu an geçici olarak kapalı.',
    outside_hours: "Otopark şu an çalışma saatleri dışında.",
    hours_conflicts: "Bu çalışma saati değişikliği mevcut rezervasyonlarla çakışıyor.",
    walk_ins_disabled: 'Bu otopark rezervasyonsuz araç kabul etmiyor.',
    spot_unavailable: 'Seçilen park yeri şu an müsait değil.',
    spot_occupied: 'Park yeri şu an dolu.',
    spot_reserved: 'Park yeri yakında başlayacak bir rezervasyon için ayrılmış.',
    spot_assigned: 'Park yeri bir abonelik için ayrılmış.',
    vehicle_already_inside: 'Bu plakalı araç zaten içeride.',
    has_reservation: 'Bu plakanın geçerli bir rezervasyonu var; QR kodu okutun veya “QR gösteremiyor” veya “Rezervasyon bu kişinin değil” seçeneğini kullanın.',
    concurrent_entry: 'Araç veya park yeri başka bir işlemde kullanılıyor. Tekrar deneyin.',
    subscription_inactive: 'Abonelik artık geçerli değil.',
    // Çıkış ve ödeme
    payment_required: 'Ödeme kaydı olmadan çıkış tamamlanamaz.',
    payment_pending: 'Ödeme kaydı beklemede; çıkış için ödemenin alınmış olması gerekir.',
    payment_insufficient:
        'Ödenen tutar güncel ücreti karşılamıyor. Süre uzadığı için ücret arttı; ödeme kaydını iptal edip yeniden hesaplayın.',
    payment_exists: 'Bu işlem için zaten bir ödeme kaydı var.',
    no_payment_needed: 'Ücret sıfır olduğu için ödeme kaydı gerekmez.',
    checkout_required: 'Önce ücreti hesaplayın (fiyat süresi dolmuş olabilir).',
    session_completed: 'Bu park işlemi zaten tamamlanmış.',
    paid_cancel_requires_admin: 'Alınmış (ödendi) bir ödemeyi yalnızca işletme yöneticisi iptal edebilir.',
    payment_locked: 'Ödendi veya iptal edilmiş kayıt değiştirilemez.',
    already_paid: 'Ödeme zaten alınmış.',
    payment_cancelled: 'İptal edilmiş ödeme kaydı güncellenemez.',
    already_cancelled: 'Kayıt zaten iptal edilmiş.',
    // Islem duzeltme
    session_not_completed: "Yalnızca tamamlanmış işlemler düzeltilebilir.",
    subscription_session: "Abonelikli işlemlerde süre düzeltmesi yapılamaz; ücret düzeltmesini kullanın.",
    no_paid_payment: "Bu işlemde alınmış (ödendi) ödeme kaydı yok.",
    time_overlap: "Düzeltilen saatler aynı plakanın veya aynı park yerinin başka bir işlemiyle çakışıyor.",
    refund_not_pending: "Bu iade kaydı beklemede değil.",
    handover_required: "Teslim için teslim kodu veya istisna bilgisi (teslim alan, gerekçe, kimlik kontrolü) gerekli.",
    pickup_code_invalid: "Teslim kodu hatalı.",
    feedback_resolved: "Bu konu çözüldü olarak işaretlendi. Sorun devam ediyorsa “Yeniden aç” ile yazın.",
    feedback_closed: "Bu geri bildirim kapatıldı; yeni bir geri bildirim oluşturun.",
    pickup_code_locked: "Teslim kodu çok kez yanlış girildi; “Kod yok / başkasına teslim” bölümünü kullanın.",
    // Rezervasyon
    not_extendable: 'Yalnızca onaylı veya devam eden rezervasyon uzatılabilir.',
    not_cancellable: 'Bu rezervasyon iptal edilemez.',
    lot_unavailable: 'Otopark şu an rezervasyona kapalı.',
    extension_conflict: 'Uzatma, çakışma nedeniyle yapılamadı.',
    // Abonelik ve kapanış
    subscriptions_disabled: 'Bu otopark abonelik satışı yapmıyor. Otopark ayarlarından abonelik modelini seçin.',
    spot_taken: 'Park yeri bu dönemde başka bir aboneye atanmış.',
    spot_has_reservations: 'Park yerinin bu dönemde rezervasyonları var; aboneliğe atanamaz.',
    subscription_expired: 'Sona ermiş abonelik iptal edilemez.',
    subscriptions_exist:
        'Bitmemiş abonelikler varken abonelik modeli değiştirilemez. Önce abonelikleri iptal edin veya bitmelerini bekleyin.',
    closure_conflicts: 'Bu kapanış mevcut rezervasyonlarla çakışıyor.',
    // Export
    export_too_large: null,
};

/** Hata/sonuç kodunun Türkçe karşılığı; bilinmiyorsa undefined. */
export function codeText(code) {
    return CODE_TEXT[code] ?? undefined;
}

export function humanize(message) {
    return MESSAGES[message] ?? message;
}

const FALLBACKS = {
    403: 'Bu işlem için yetkiniz yok.',
    404: 'Kayıt bulunamadı.',
    419: 'Oturumunuzun süresi doldu. Sayfayı yenileyip tekrar deneyin.',
    429: 'Çok fazla deneme yaptınız. Lütfen biraz bekleyip tekrar deneyin.',
    500: 'Beklenmeyen bir hata oluştu. Lütfen tekrar deneyin.',
};

function xsrfToken() {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]*)/);

    return match ? decodeURIComponent(match[1]) : '';
}

/** Aynı sunucudaki /api/v1 uçlarını oturum çerezi ve CSRF belirteciyle çağırır. */
export async function api(method, url, body) {
    let response;

    try {
        response = await fetch(url, {
            method,
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-XSRF-TOKEN': xsrfToken(),
            },
            body: body === undefined ? undefined : JSON.stringify(body),
        });
    } catch (_) {
        throw new ApiError(0, 'Sunucuya ulaşılamadı. Bağlantınızı kontrol edip tekrar deneyin.');
    }

    let data = null;

    try {
        data = await response.json();
    } catch (_) {
        // gövde yok (örneğin 204)
    }

    if (response.ok) {
        return data;
    }

    if (response.status === 401 && document.body.dataset.authenticated === '1') {
        window.location.href = '/login';
        throw new ApiError(401, 'Oturumunuz sona erdi.');
    }

    const fallback = FALLBACKS[Math.min(response.status, 500)] ?? 'İşlem başarısız oldu.';
    let message;

    // Sunucu hatasının teknik ayrıntısı ekrana yazılmaz; Sistem Günlüğü'nde durur.
    if ([419, 429].includes(response.status) || response.status >= 500) {
        message = fallback;
    } else {
        message = CODE_TEXT[data?.code] || humanize(data?.message) || fallback;
    }

    throw new ApiError(response.status, message, data?.errors || {}, data);
}
