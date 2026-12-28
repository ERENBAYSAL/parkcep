<?php

namespace App\Services;

use App\Models\User;
use App\Support\UserAgent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Giriş yapılan cihazları hatırlar. Daha önce görülmemiş bir cihazdan girişte (hesabın ilk girişi hariç)
 * güvenlik e-postası gönderir. Cihaz = kanal + tarayıcı/işletim sistemi (IP değişimi tek başına uyarı üretmez).
 */
class LoginDeviceTracker
{
    public function __construct(private SecurityMailer $mailer) {}

    public function record(User $user, string $channel, ?string $deviceName = null, ?Request $request = null): void
    {
        try {
            $request ??= request();

            $label = $this->label($channel, $deviceName, (string) $request->userAgent());
            $fingerprint = hash('sha256', $channel.'|'.$label);
            $ip = $request->ip();

            $known = DB::table('login_devices')->where('user_id', $user->id)->where('fingerprint', $fingerprint);

            if ($known->exists()) {
                $known->update(['last_seen_at' => now(), 'ip_address' => $ip]);

                return;
            }

            $hadAnyDevice = DB::table('login_devices')->where('user_id', $user->id)->exists();

            DB::table('login_devices')->insertOrIgnore([
                'user_id' => $user->id,
                'fingerprint' => $fingerprint,
                'label' => $label,
                'ip_address' => $ip,
                'first_seen_at' => now(),
                'last_seen_at' => now(),
            ]);

            if ($hadAnyDevice) {
                $this->mailer->newDeviceLogin($user, $label, $ip);
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function label(string $channel, ?string $deviceName, string $agent): string
    {
        if ($channel === 'api') {
            $named = match (strtolower((string) $deviceName)) {
                'ios' => 'iPhone / iPad uygulaması',
                'android' => 'Android uygulaması',
                default => null,
            };

            if ($named !== null) {
                return $named;
            }
        }

        return UserAgent::describe($agent);
    }
}
