<?php

namespace App\Services;

use App\Mail\PasswordResetMail;
use App\Mail\VerifyEmailMail;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Hesap e-postalari. Gonderim hatasi temel islemleri (kayit, giris vb.) bozmaz:
 * hata raporlanir ve kullanici yeni baglanti isteyebilir.
 */
class AccountMailer
{
    public function __construct(private OneTimeTokenService $tokens) {}

    public function sendVerification(User $user): void
    {
        try {
            $token = $this->tokens->issue($user, OneTimeTokenService::EMAIL_VERIFICATION);
            Mail::to($user->email)->send(new VerifyEmailMail($user, $token));
        } catch (Throwable $e) {
            report($e);
        }
    }

    public function sendPasswordReset(User $user): void
    {
        try {
            $token = $this->tokens->issue($user, OneTimeTokenService::PASSWORD_RESET);
            Mail::to($user->email)->send(new PasswordResetMail($user, $token));
        } catch (Throwable $e) {
            report($e);
        }
    }
}
