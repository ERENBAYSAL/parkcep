<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Carbon;

/** Örnek verilerle tüm e-postalar: yerelde /dev/mail önizleme sayfası ve testler için. */
final class MailSamples
{
    /** @return array<string, Mailable> */
    public static function all(): array
    {
        $user = (new User)->forceFill(['name' => 'Ayşe Yılmaz', 'email' => 'ayse@example.com']);
        $at = Carbon::create(2026, 11, 26, 14, 30, 0, 'Europe/Istanbul');

        return [
            'verify' => new VerifyEmailMail($user, 'ornek-belirtec'),
            'reset' => new PasswordResetMail($user, 'ornek-belirtec'),
            'password-changed' => Notices::passwordChanged($user->name, false, $at),
            'password-reset-done' => Notices::passwordChanged($user->name, true, $at),
            'email-changed' => Notices::emailChanged($user->name, 'yeni.adres@example.com', $at),
            'new-device' => Notices::newDevice($user->name, 'Chrome · macOS', '203.0.113.7', $at),
            'two-factor-reset' => Notices::twoFactorReset($user->name, $at),
            'account-deleted' => Notices::accountDeleted($user->name, $at),
            'reservation' => Notices::notification(
                $user->name,
                'Rezervasyonunuz onaylandı',
                'Merkez Otopark otoparkında A-12 numaralı park yeri 27 Kasım 2026, 10:00 - 12:00 için ayrıldı. Plaka: 34 ABC 123. Girişte QR kodunuzu gösterin.'
            ),
            'feedback-reply' => Notices::feedbackReply($user->name, 'Giriş ekranı açılmıyor'),
        ];
    }
}
