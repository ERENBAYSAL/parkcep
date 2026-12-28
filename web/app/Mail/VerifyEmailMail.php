<?php

namespace App\Mail;

use App\Models\User;
use App\Services\OneTimeTokenService;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class VerifyEmailMail extends Mailable
{
    public function __construct(public User $user, public string $token) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: config('app.name').' - E-posta doğrulama');
    }

    public function content(): Content
    {
        $url = rtrim((string) config('app.url'), '/').'/email/verify?'.http_build_query([
            'email' => $this->user->email,
            'token' => $this->token,
        ]);

        $hours = intdiv(OneTimeTokenService::ttlMinutes(OneTimeTokenService::EMAIL_VERIFICATION), 60);

        return new Content(
            html: 'mail.html.notice',
            text: 'mail.verify-email',
            with: [
                'name' => $this->user->name,
                'appName' => config('app.name'),
                'url' => $url,
                'hours' => $hours,
                // HTML sürümü için
                'title' => 'E-posta adresinizi doğrulayın',
                'lines' => [
                    config('app.name').' hesabınızı kullanmaya başlamak için e-posta adresinizi doğrulayın.',
                    'Bağlantı '.$hours.' saat geçerlidir ve yalnızca bir kez kullanılabilir.',
                ],
                'buttonLabel' => 'E-postamı doğrula',
                'footnote' => 'Bu işlemi siz başlatmadıysanız bu e-postayı yok sayabilirsiniz.',
                'showPreferences' => false,
                'preferencesUrl' => rtrim((string) config('app.url'), '/').'/account',
            ],
        );
    }
}
