<?php

namespace App\Mail;

use App\Models\User;
use App\Services\OneTimeTokenService;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class PasswordResetMail extends Mailable
{
    public function __construct(public User $user, public string $token) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: config('app.name').' - Parola sıfırlama');
    }

    public function content(): Content
    {
        $url = rtrim((string) config('app.url'), '/').'/password/reset?'.http_build_query([
            'email' => $this->user->email,
            'token' => $this->token,
        ]);

        $minutes = OneTimeTokenService::ttlMinutes(OneTimeTokenService::PASSWORD_RESET);

        return new Content(
            html: 'mail.html.notice',
            text: 'mail.password-reset',
            with: [
                'name' => $this->user->name,
                'appName' => config('app.name'),
                'url' => $url,
                'minutes' => $minutes,
                // HTML sürümü için
                'title' => 'Parolanızı sıfırlayın',
                'lines' => [
                    'Hesabınız için parola sıfırlama isteği aldık. Yeni parolanızı belirlemek için aşağıdaki düğmeyi kullanın.',
                    'Bağlantı '.$minutes.' dakika geçerlidir ve yalnızca bir kez kullanılabilir.',
                ],
                'buttonLabel' => 'Parolamı sıfırla',
                'footnote' => 'Bu isteği siz yapmadıysanız bu e-postayı yok sayın; parolanız değişmeyecektir.',
                'showPreferences' => false,
                'preferencesUrl' => rtrim((string) config('app.url'), '/').'/account',
            ],
        );
    }
}
