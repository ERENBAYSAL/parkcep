<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\PersonalAccessToken;

/** Kullanıcının açık oturumları: web oturumları (sessions tablosu) ve mobil/API belirteçleri. */
class AccountSessionService
{
    /** @return array{web: ?string, token: ?int} */
    public function current(Request $request): array
    {
        $token = $request->user()?->currentAccessToken();

        return [
            'web' => $request->hasSession() ? $request->session()->getId() : null,
            'token' => $token instanceof PersonalAccessToken ? (int) $token->id : null,
        ];
    }

    /** @param array{web: ?string, token: ?int} $current */
    public function list(User $user, array $current): array
    {
        $items = [];

        if (Schema::hasTable('sessions')) {
            foreach (DB::table('sessions')->where('user_id', $user->id)->get() as $row) {
                $items[] = [
                    'key' => 'web-'.$row->id,
                    'kind' => 'web',
                    'label' => $this->describeAgent((string) $row->user_agent).' (web)',
                    'ip' => $row->ip_address,
                    'last_active_at' => Carbon::createFromTimestampUTC((int) $row->last_activity)->toIso8601String(),
                    'created_at' => null,
                    'current' => $current['web'] !== null && $row->id === $current['web'],
                ];
            }
        }

        $tokens = $user->tokens()->where('name', '!=', TokenIssuer::CHALLENGE_NAME)->orderByDesc('id')->get();

        foreach ($tokens as $token) {
            $items[] = [
                'key' => 'token-'.$token->id,
                'kind' => 'api',
                'label' => $this->describeToken((string) $token->name),
                'ip' => null,
                'last_active_at' => ($token->last_used_at ?? $token->created_at)?->toIso8601String(),
                'created_at' => $token->created_at?->toIso8601String(),
                'current' => $current['token'] !== null && (int) $token->id === $current['token'],
            ];
        }

        usort($items, function (array $a, array $b) {
            return [$b['current'], (string) $b['last_active_at']] <=> [$a['current'], (string) $a['last_active_at']];
        });

        return $items;
    }

    /** Oturum anahtarının sahibi bu kullanıcı mı? (web-<id> veya token-<id>) */
    public function exists(User $user, string $key): bool
    {
        if (str_starts_with($key, 'token-')) {
            return $user->tokens()
                ->where('name', '!=', TokenIssuer::CHALLENGE_NAME)
                ->whereKey((int) substr($key, 6))
                ->exists();
        }

        if (str_starts_with($key, 'web-') && Schema::hasTable('sessions')) {
            return DB::table('sessions')->where('id', substr($key, 4))->where('user_id', $user->id)->exists();
        }

        return false;
    }

    public function isCurrent(string $key, array $current): bool
    {
        if (str_starts_with($key, 'token-')) {
            return $current['token'] !== null && (int) substr($key, 6) === $current['token'];
        }

        return $current['web'] !== null && substr($key, 4) === $current['web'];
    }

    public function revoke(User $user, string $key): void
    {
        if (str_starts_with($key, 'token-')) {
            $user->tokens()->whereKey((int) substr($key, 6))->delete();

            return;
        }

        DB::table('sessions')->where('id', substr($key, 4))->where('user_id', $user->id)->delete();
    }

    /** Bu cihaz dışındaki oturum sayısı. */
    public function othersCount(User $user, array $current): int
    {
        return count(array_filter($this->list($user, $current), fn (array $item) => ! $item['current']));
    }

    private function describeAgent(string $agent): string
    {
        $os = match (true) {
            (bool) preg_match('/iPhone|iPad|iPod/i', $agent) => 'iOS',
            (bool) preg_match('/Android/i', $agent) => 'Android',
            (bool) preg_match('/Windows/i', $agent) => 'Windows',
            (bool) preg_match('/Macintosh|Mac OS X/i', $agent) => 'macOS',
            (bool) preg_match('/Linux/i', $agent) => 'Linux',
            default => 'Bilinmeyen cihaz',
        };

        $browser = match (true) {
            (bool) preg_match('/Edg\//i', $agent) => 'Edge',
            (bool) preg_match('/OPR\/|Opera/i', $agent) => 'Opera',
            (bool) preg_match('/Firefox|FxiOS/i', $agent) => 'Firefox',
            (bool) preg_match('/Chrome|CriOS/i', $agent) => 'Chrome',
            (bool) preg_match('/Safari/i', $agent) => 'Safari',
            default => 'Tarayıcı',
        };

        return "{$browser} · {$os}";
    }

    private function describeToken(string $name): string
    {
        return match (strtolower($name)) {
            'ios' => 'iPhone / iPad uygulaması',
            'android' => 'Android uygulaması',
            'mobile' => 'Mobil uygulama',
            'web' => 'Web (belirteç)',
            default => 'Uygulama ('.$name.')',
        };
    }
}
