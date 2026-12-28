<?php

namespace App\Services;

use App\Mail\NoticeMail;
use App\Mail\Notices;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Güvenlik e-postaları: kapatılamaz; gönderim hatası asıl işlemi asla bozmaz. */
class SecurityMailer
{
    public function passwordChanged(User $user, bool $reset = false): void
    {
        $this->send($user->email, Notices::passwordChanged($user->name, $reset, now()));
    }

    /** Eski adrese gider: değişikliği hesap sahibi fark edebilsin. */
    public function emailChanged(User $user, string $oldEmail): void
    {
        $this->send($oldEmail, Notices::emailChanged($user->name, $user->email, now()));
    }

    public function newDeviceLogin(User $user, string $device, ?string $ip): void
    {
        $this->send($user->email, Notices::newDevice($user->name, $device, $ip, now()));
    }

    public function twoFactorReset(User $user): void
    {
        $this->send($user->email, Notices::twoFactorReset($user->name, now()));
    }

    public function accountDeleted(string $email, string $name): void
    {
        $this->send($email, Notices::accountDeleted($name, now()));
    }

    /** Firma başvurusunun sonucu. */
    public function businessReviewed(User $admin, bool $approved, ?string $reason = null): void
    {
        $this->send($admin->email, Notices::businessReviewed($admin->name, $approved, $reason));
    }

    private function send(string $to, NoticeMail $mail): void
    {
        if (str_ends_with($to, '.invalid')) {
            return;
        }

        try {
            Mail::to($to)->send($mail);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
