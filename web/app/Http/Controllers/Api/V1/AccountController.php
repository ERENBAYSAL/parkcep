<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\AccountDeletionService;
use App\Services\AccountMailer;
use App\Services\AccountSessionService;
use App\Services\SecurityMailer;
use App\Services\SessionRevoker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Hesabım: profil, açık oturumlar ve hesap silme (müşteri). */
class AccountController extends Controller
{
    public function __construct(
        private AccountSessionService $sessions,
        private SessionRevoker $revoker,
        private AccountDeletionService $deletion,
    ) {}

    public function profile(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'min:3', 'max:150'],
            'email' => ['sometimes', 'string', 'email', 'max:190'],
            'current_password' => ['nullable', 'string', 'max:255'],
        ]);

        if (! array_key_exists('name', $data) && ! array_key_exists('email', $data)) {
            throw ValidationException::withMessages(['name' => ['Değiştirilecek bir bilgi girin.']]);
        }

        $changes = [];
        $emailChanged = false;

        if (isset($data['name']) && trim($data['name']) !== $user->name) {
            $changes['name'] = trim($data['name']);
        }

        if (isset($data['email'])) {
            $email = Str::lower(trim($data['email']));

            if ($email !== Str::lower($user->email)) {
                // E-posta giriş kimliğidir: değiştirmek için mevcut parola gerekir.
                if (! Hash::check((string) ($data['current_password'] ?? ''), $user->password)) {
                    throw ValidationException::withMessages(['current_password' => ['Mevcut parola hatalı.']]);
                }

                if (User::where('email', $email)->where('id', '!=', $user->id)->exists()) {
                    throw ValidationException::withMessages(['email' => ['Bu e-posta adresi başka bir hesapta kullanılıyor.']]);
                }

                $changes['email'] = $email;
                $emailChanged = true;
            }
        }

        if ($changes !== []) {
            $oldEmail = $user->email;
            $verifyAgain = $emailChanged && $user->isCustomer();

            DB::transaction(function () use ($user, $changes, $verifyAgain) {
                $user->forceFill($changes + ($verifyAgain ? ['email_verified_at' => null] : []))->save();

                AuditLog::record('account.profile_updated', $user, ['fields' => array_keys($changes)], $user->business_id, $user);
            });

            if ($verifyAgain) {
                app(AccountMailer::class)->sendVerification($user);
            }

            if ($emailChanged) {
                app(SecurityMailer::class)->emailChanged($user, $oldEmail);
            }
        }

        $user->refresh();

        return response()->json(['data' => [
            'name' => $user->name,
            'email' => $user->email,
            'email_verified' => $user->email_verified_at !== null,
        ]]);
    }

    public function sessions(Request $request): JsonResponse
    {
        $current = $this->sessions->current($request);

        return response()->json(['data' => $this->sessions->list($request->user(), $current)]);
    }

    public function revokeSession(Request $request, string $key): JsonResponse
    {
        $user = $request->user();
        $current = $this->sessions->current($request);

        if (! $this->sessions->exists($user, $key)) {
            return response()->json(['message' => 'Oturum bulunamadı.', 'code' => 'session_not_found'], 404);
        }

        if ($this->sessions->isCurrent($key, $current)) {
            return response()->json([
                'message' => 'Bu cihazdaki oturumu kapatmak için çıkış yapın.',
                'code' => 'cannot_revoke_current',
            ], 409);
        }

        $this->sessions->revoke($user, $key);

        AuditLog::record('account.session_revoked', $user, ['kind' => str_starts_with($key, 'web-') ? 'web' : 'api'], $user->business_id, $user);

        return response()->json(['message' => 'Oturum kapatıldı.']);
    }

    public function revokeOtherSessions(Request $request): JsonResponse
    {
        $user = $request->user();
        $current = $this->sessions->current($request);
        $count = $this->sessions->othersCount($user, $current);

        $this->revoker->revokeAll($user, $current['web'], $current['token']);

        AuditLog::record('account.sessions_revoked', $user, ['count' => $count], $user->business_id, $user);

        return response()->json(['message' => 'Diğer tüm oturumlar kapatıldı.', 'revoked' => $count]);
    }

    /** Müşterinin kendi hesabını silmesi (anonimleştirme). */
    public function destroy(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $request->validate(['password' => ['required', 'string', 'max:255']]);

        if (! Hash::check((string) $request->input('password'), $user->password)) {
            throw ValidationException::withMessages(['password' => ['Parola hatalı.']]);
        }

        $blockers = $this->deletion->blockers($user);

        if ($blockers !== []) {
            return response()->json([
                'message' => 'Aktif rezervasyonunuz, aboneliğiniz veya otoparktaki aracınız varken hesap silinemez. Önce bunları iptal edin veya tamamlanmasını bekleyin.',
                'code' => 'account_has_active_items',
                'blockers' => $blockers,
            ], 409);
        }

        $email = $user->email;
        $name = $user->name;

        $this->deletion->anonymize($user);

        app(SecurityMailer::class)->accountDeleted($email, $name);

        return response()->json(['message' => 'Hesabınız silindi.']);
    }
}
