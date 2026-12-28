<?php

namespace App\Support;

/** Web arayuzunde kullaniciya gosterilen giris mesajlari (AccountGate mesajlari sunucuda ASCII). */
final class WebMessages
{
    public const BAD_CREDENTIALS = 'E-posta veya parola hatalı.';

    public const CUSTOMER_ON_WEB = 'Bu panel işletme ve platform hesapları içindir. Müşteriler mobil uygulamayı kullanır.';

    public const SESSION_EXPIRED = 'Oturum süresi doldu. Lütfen yeniden giriş yapın.';

    public const TOO_MANY_CODES = 'Çok fazla hatalı deneme. Lütfen yeniden giriş yapın.';

    private const REASONS = [
        'Hesap devre disi.' => 'Hesabınız devre dışı bırakılmış.',
        'Isletme basvurusu onay bekliyor.' => 'İşletme başvurunuz inceleniyor. Onaylandığında e-posta ile bilgilendirileceksiniz.',
        'Isletme basvurusu onaylanmadi.' => 'İşletme başvurunuz onaylanmadı. Ayrıntı için destek ekibiyle iletişime geçin.',
        'Isletme hesabi devre disi.' => 'İşletmenizin hesabı devre dışı bırakılmış.',
        'Hesap henuz aktive edilmemis.' => 'Hesabınız henüz aktive edilmemiş. Size verilen aktivasyon koduyla hesabınızı etkinleştirin.',
    ];

    public static function forReason(?string $reason): string
    {
        return self::REASONS[$reason] ?? 'Bu hesapla giriş yapılamıyor.';
    }
}
