<?php

namespace App\Mail;

use Illuminate\Support\Carbon;

/** E-posta metinlerinin tek kaynağı: gerçek gönderim de önizleme sayfası da buradan beslenir. */
final class Notices
{
    private static function url(string $path): string
    {
        return rtrim((string) config('app.url'), '/').$path;
    }

    private static function time(Carbon $at): string
    {
        return $at->copy()->timezone('Europe/Istanbul')->format('d.m.Y H:i').' (Türkiye saati)';
    }

    private static function mask(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return $local === '' || $domain === '' ? $email : mb_substr($local, 0, 1).'***@'.$domain;
    }

    public static function passwordChanged(string $name, bool $reset, Carbon $at): NoticeMail
    {
        $what = $reset ? 'sıfırlandı' : 'değiştirildi';

        return new NoticeMail($name, $reset ? 'Parolanız sıfırlandı' : 'Parolanız değiştirildi', [
            'Hesabınızın parolası '.self::time($at).' tarihinde '.$what.'.',
            'Güvenliğiniz için diğer cihazlardaki tüm oturumlarınız kapatıldı.',
            'Bu işlemi siz yapmadıysanız hesabınız ele geçirilmiş olabilir: parolanızı hemen sıfırlayın ve destek ekibine geri bildirim gönderin.',
        ], 'Hesabıma git', self::url('/login'));
    }

    public static function emailChanged(string $name, string $newEmail, Carbon $at): NoticeMail
    {
        return new NoticeMail($name, 'E-posta adresiniz değiştirildi', [
            'Hesabınızın e-posta adresi '.self::time($at).' tarihinde '.self::mask($newEmail).' olarak değiştirildi.',
            'Bu bilgi, değişiklikten önceki adresinize gönderildi.',
            'Bu değişikliği siz yapmadıysanız hesabınızın parolasını hemen değiştirin ve destek ekibine geri bildirim gönderin.',
        ], 'Hesabıma git', self::url('/login'));
    }

    public static function newDevice(string $name, string $device, ?string $ip, Carbon $at): NoticeMail
    {
        return new NoticeMail($name, 'Yeni cihazdan giriş', array_values(array_filter([
            'Hesabınıza daha önce kullanmadığınız bir cihazdan giriş yapıldı.',
            'Cihaz: '.$device,
            $ip ? 'IP adresi: '.$ip : null,
            'Zaman: '.self::time($at),
            'Bu sizseniz bir şey yapmanız gerekmez. Siz değilseniz parolanızı hemen değiştirin ve açık oturumlarınızı Hesabım sayfasından kapatın.',
        ])), 'Oturumlarımı gör', self::url('/account'));
    }

    public static function twoFactorReset(string $name, Carbon $at): NoticeMail
    {
        return new NoticeMail($name, 'İki aşamalı doğrulamanız sıfırlandı', [
            'Hesabınızın iki aşamalı doğrulaması '.self::time($at).' tarihinde platform yönetimi tarafından sıfırlandı.',
            'Bir sonraki girişinizde doğrulamayı yeniden kurmanız istenecek.',
            'Bunu siz istemediyseniz parolanızı hemen değiştirin ve destek ekibine geri bildirim gönderin.',
        ], 'Giriş yap', self::url('/login'));
    }

    public static function businessReviewed(string $name, bool $approved, ?string $reason = null): NoticeMail
    {
        return $approved
            ? new NoticeMail($name, 'İşletme hesabınız onaylandı', [
                'Başvurunuz incelendi ve işletme hesabınız kullanıma açıldı.',
                'Başvuruda belirlediğiniz e-posta ve parola ile giriş yapabilirsiniz. İlk girişte iki aşamalı doğrulama kurmanız istenecek.',
            ], 'Giriş yap', self::url('/login'))
            : new NoticeMail($name, 'İşletme başvurunuz onaylanmadı', [
                'Başvurunuz incelendi ve bu aşamada onaylanamadı.',
                ...($reason ? ["Gerekçe: {$reason}"] : []),
                'Bilgilerinizde eksik veya hata olduğunu düşünüyorsanız destek ekibiyle iletişime geçin.',
            ]);
    }

    public static function accountDeleted(string $name, Carbon $at): NoticeMail
    {
        return new NoticeMail($name, 'Hesabınız silindi', [
            'Hesabınız '.self::time($at).' tarihinde, isteğiniz üzerine silindi.',
            'Adınız ve e-posta adresiniz sistemden kaldırıldı, tüm oturumlarınız kapatıldı.',
            'Otoparkların yasal kayıtları (park işlemleri, ödemeler, plaka) işletmelerde saklanmaya devam eder.',
            'Bu işlemi siz yapmadıysanız bu e-postaya yanıt vermek yerine destek ekibiyle iletişime geçin.',
        ]);
    }

    public static function notification(string $name, string $title, string $body): NoticeMail
    {
        return new NoticeMail($name, $title, [$body], 'Bildirimlerimi aç', self::url('/notifications'), null, true);
    }

    public static function feedbackReply(string $name, string $subject): NoticeMail
    {
        return new NoticeMail($name, 'Geri bildiriminize yanıt verildi', [
            '“'.$subject.'” konulu geri bildiriminize destek ekibi yanıt verdi.',
            'Yanıtı görmek için geri bildirim sayfasını açın.',
        ], 'Yanıtı görüntüle', self::url('/feedback'), null, true);
    }
}
