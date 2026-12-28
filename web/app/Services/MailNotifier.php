<?php

namespace App\Services;

use App\Mail\NoticeMail;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Tercihe bağlı e-posta kopyası: kullanıcı o kategoride e-posta istemiyorsa veya hesap kullanılamıyorsa göndermez. */
class MailNotifier
{
    public function __construct(private NotificationPreferenceService $preferences) {}

    public function send(User $user, string $category, NoticeMail $mail): bool
    {
        try {
            if (! $this->deliverable($user) || ! $this->preferences->resolve($user->id, $category)['email']) {
                return false;
            }

            Mail::to($user->email)->send($mail);

            return true;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    private function deliverable(User $user): bool
    {
        return $user->is_active
            && $user->anonymized_at === null
            && ! str_ends_with($user->email, '.invalid');
    }
}
