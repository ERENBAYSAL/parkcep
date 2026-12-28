<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\AuthorizedPickup;
use App\Models\ParkingSession;
use App\Models\Reservation;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Müşterinin kendi hesabını silmesi = anonimleştirme.
 *
 * Kullanıcı satırı kalır (işletmenin işlem, ödeme ve rezervasyon kayıtları yasal kayıt olarak ona bağlıdır);
 * ad ve e-posta silinir, parola geçersizleşir, tüm oturumlar kapanır.
 */
class AccountDeletionService
{
    public function __construct(private SessionRevoker $revoker) {}

    /** Silmeyi engelleyen açık işler ({alan => adet}); boşsa silinebilir. */
    public function blockers(User $user): array
    {
        $plates = Vehicle::where('user_id', $user->id)->pluck('plate');

        $blockers = [
            'reservations' => Reservation::withoutGlobalScopes()
                ->where('user_id', $user->id)
                ->where(function ($query) {
                    $query->where(fn ($q) => $q->where('status', 'confirmed')->where('ends_at', '>', now()))
                        ->orWhere('status', 'in_progress')
                        ->orWhere(fn ($q) => $q->where('status', 'held')->where('hold_expires_at', '>', now()));
                })
                ->count(),
            'subscriptions' => Subscription::withoutGlobalScopes()
                ->where('user_id', $user->id)
                ->whereNull('cancelled_at')
                ->where('ends_at', '>', now())
                ->count(),
            'vehicles_inside' => $plates->isEmpty() ? 0 : ParkingSession::withoutGlobalScopes()
                ->where('status', 'active')
                ->whereIn('plate', $plates)
                ->count(),
        ];

        return array_filter($blockers);
    }

    public function anonymize(User $user): void
    {
        DB::transaction(function () use ($user) {
            $id = $user->id;

            // Başkalarına verilmiş teslim yetkileri iptal edilir; yetkili kişilerin telefonları silinir.
            AuthorizedPickup::where('user_id', $id)->whereNull('revoked_at')->get()
                ->each(fn (AuthorizedPickup $pickup) => $pickup->forceFill(['revoked_at' => now(), 'phone' => null])->save());

            // Araçlar hesaptan kalkar (yumuşak silme); geçmiş işlemlerdeki plaka kayıtları işletmede kalır.
            Vehicle::where('user_id', $id)->get()->each(fn (Vehicle $vehicle) => $vehicle->delete());

            $user->forceFill([
                'name' => 'Silinmiş kullanıcı',
                'email' => 'silinmis-'.$id.'-'.Str::lower(Str::random(8)).'@silinmis.invalid',
                'password' => Hash::make(Str::random(40)),
                'email_verified_at' => null,
                'remember_token' => null,
                'is_active' => false,
                'anonymized_at' => now(),
            ])->save();

            AuditLog::record('account.deleted', $user, ['self_service' => true], null, $user);
        });

        $this->revoker->revokeAll($user->fresh(), null, null);
    }
}
