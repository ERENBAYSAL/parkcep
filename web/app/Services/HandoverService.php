<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\AuthorizedPickup;
use App\Models\ParkingLot;
use App\Models\ParkingSession;
use App\Models\Reservation;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Arac bilgisi ve teslim guvenligi.
 *
 * Girişte araç sahibine 6 haneli bir teslim kodu verilir (fişte basılır). Kodun düz metni VERITABANINDA TUTULMAZ:
 * yalnızca HMAC özeti saklanır ve çıkış tamamlanınca silinir. Çıkışta kod doğrulanır; kod yoksa veya araç başkasına
 * teslim ediliyorsa personel "istisna" bilgisini (kim, ilişki, gerekçe, kimlik kontrolü) kaydeder. İstisnalar
 * denetim kaydına da yazılır.
 *
 * Modlar (otopark başına): off (kapalı) | strict (açık: doğru kod girilmeden çıkış yapılamaz).
 * Kodu kaybolan veya politika açılmadan önce girdiği için kodu hiç olmayan araç, yalnızca kayıtlı teslim yetkilisi ya da
 * istisna bilgisiyle (teslim alan, gerekçe, kimlik kontrolü) çıkabilir.
 */
class HandoverService
{
    public const MODE_OFF = 'off';

    public const MODE_STRICT = 'strict';

    public const MODES = [self::MODE_OFF, self::MODE_STRICT];

    public const MAX_CODE_ATTEMPTS = 5;

    public function modeOf(ParkingLot $lot): string
    {
        // Eski "record" (kod verilir, zorunlu değil) ayarı da artık kodu zorunlu tutar.
        return in_array($lot->handover_mode, [self::MODE_STRICT, 'record'], true) ? self::MODE_STRICT : self::MODE_OFF;
    }

    /**
     * Girişte: araç ve bırakan kişi bilgilerini yazar; moda göre teslim kodu üretir.
     * Dönen düz metin kod YALNIZCA bu yanıtta görünür.
     */
    public function recordEntry(ParkingSession $session, ParkingLot $lot, array $details): ?string
    {
        $fill = [
            'vehicle_brand' => $this->clean($details['vehicle_brand'] ?? null),
            'vehicle_model' => $this->clean($details['vehicle_model'] ?? null),
            'vehicle_color' => $this->clean($details['vehicle_color'] ?? null),
            'drop_off_name' => $this->clean($details['drop_off_name'] ?? null),
            'drop_off_phone' => $this->clean($details['drop_off_phone'] ?? null),
        ];

        $code = null;

        if ($this->modeOf($lot) !== self::MODE_OFF) {
            $code = (string) random_int(100000, 999999);
            $fill['pickup_code_hash'] = $this->hash($session, $code);
        }

        $session->forceFill($fill)->save();

        return $code;
    }

    /**
     * Çıkıştan ÖNCE: teslim kuralını doğrular; çıkış sonrası kaydedilecek teslim bilgisini döndürür.
     * Yanlış kod denemesi sayılır ve kalıcıdır.
     *
     * @return array{type: ?string, name: ?string, phone: ?string, relation: ?string, reason: ?string, id_checked: ?bool}
     */
    public function verifyExit(ParkingLot $lot, ParkingSession $session, array $input): array
    {
        $mode = $this->modeOf($lot);
        $code = trim((string) ($input['pickup_code'] ?? ''));
        $reason = $this->clean($input['exception_reason'] ?? null);
        $name = $this->clean($input['pickup_name'] ?? null);
        $phone = $this->clean($input['pickup_phone'] ?? null);
        $relation = $this->clean($input['pickup_relation'] ?? null);
        $idChecked = filter_var($input['id_checked'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $hasCode = $session->pickup_code_hash !== null;

        if ($code !== '' && $hasCode) {
            if ((int) $session->pickup_attempts >= self::MAX_CODE_ATTEMPTS) {
                throw $this->fail('Teslim kodu cok fazla yanlis girildi; istisna teslim bilgisini kullanin.', 'pickup_code_locked', 423);
            }

            if (hash_equals((string) $session->pickup_code_hash, $this->hash($session, $code))) {
                return $this->plan('code', $name, $phone, $relation, null, $idChecked ?: null);
            }

            DB::table('parking_sessions')->where('id', $session->id)->increment('pickup_attempts');

            $left = max(0, self::MAX_CODE_ATTEMPTS - ((int) $session->pickup_attempts + 1));

            throw $this->fail("Teslim kodu hatali. Kalan deneme: {$left}.", 'pickup_code_invalid', 422, ['attempts_left' => $left]);
        }

        if ($code !== '') {
            throw $this->fail('Bu araca girişte teslim kodu verilmemiş; teslim alan kişinin bilgilerini girin.', 'pickup_code_missing', 422);
        }

        $authorizedId = (int) ($input['authorized_pickup_id'] ?? 0);

        if ($authorizedId > 0) {
            $pickup = $this->authorizedPickupsFor($session)->firstWhere('id', $authorizedId);

            if ($pickup === null) {
                throw $this->fail('Secilen yetkili kisi bu arac icin gecerli degil.', 'authorized_pickup_invalid', 422);
            }

            if (! $idChecked) {
                throw ValidationException::withMessages(['id_checked' => ['Kimlik kontrolunun yapildigini onaylayin.']]);
            }

            return $this->plan('authorized', $pickup->name, $pickup->phone, $pickup->relation, null, true);
        }

        if ($reason !== null) {
            $errors = [];

            if ($name === null) {
                $errors['pickup_name'] = ['Teslim alan kisinin adini girin.'];
            }

            if (! $idChecked) {
                $errors['id_checked'] = ['Kimlik kontrolunun yapildigini onaylayin.'];
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            return $this->plan('exception', $name, $phone, $relation, $reason, true);
        }

        if ($mode === self::MODE_STRICT) {
            throw $this->fail('Çıkış için doğru teslim kodunu veya teslim alan kişinin bilgilerini (ad, gerekçe, kimlik kontrolü) girin.', 'handover_required', 409);
        }

        if ($name !== null || $phone !== null || $relation !== null) {
            return $this->plan('unverified', $name, $phone, $relation, null, null);
        }

        return $this->plan(null, null, null, null, null, null);
    }

    /** Çıkış tamamlandıktan sonra: teslim bilgisini yazar, kod özetini siler, istisnayı denetim kaydına işler. */
    public function recordExit(ParkingSession $session, array $plan, User $operator): void
    {
        $fill = ['pickup_code_hash' => null];

        if ($plan['type'] !== null) {
            $fill += [
                'handover_type' => $plan['type'],
                'pickup_name' => $plan['name'],
                'pickup_phone' => $plan['phone'],
                'pickup_relation' => $plan['relation'],
                'handover_reason' => $plan['reason'],
                'handover_id_checked' => $plan['id_checked'],
            ];
        }

        $session->forceFill($fill)->save();

        if ($plan['type'] === 'authorized') {
            AuditLog::record('session.handover_authorized', $session, [
                'plate' => $session->plate,
                'pickup_name' => $plan['name'],
                'pickup_relation' => $plan['relation'],
                'id_checked' => true,
            ], $session->business_id, $operator);
        }

        if ($plan['type'] === 'exception') {
            AuditLog::record('session.handover_exception', $session, [
                'plate' => $session->plate,
                'drop_off_name' => $session->drop_off_name,
                'pickup_name' => $plan['name'],
                'pickup_phone' => $plan['phone'],
                'pickup_relation' => $plan['relation'],
                'reason' => $plan['reason'],
                'id_checked' => true,
            ], $session->business_id, $operator);
        }
    }

    /**
     * Araç sahibinin tanımladığı, geçerli (iptal edilmemiş, süresi dolmamış) teslim yetkilileri.
     *
     * Sahip yalnızca bu girişin rezervasyonundan veya aboneliğinden bilinir. Plakaya bakılmaz: plakayı herkes kendi
     * hesabına ekleyebildiği için, plakadan bulunan "sahip" aracı almaya çalışan bir yabancı olabilir.
     */
    public function authorizedPickupsFor(ParkingSession $session): Collection
    {
        $link = $session->reservation_id !== null
            ? Reservation::withoutGlobalScopes()->find($session->reservation_id)
            : ($session->subscription_id !== null ? Subscription::withoutGlobalScopes()->find($session->subscription_id) : null);

        if ($link === null) {
            return collect();
        }

        return AuthorizedPickup::query()
            ->where('user_id', $link->user_id)
            ->whereNull('revoked_at')
            ->where(fn ($query) => $query->whereNull('valid_until')->orWhere('valid_until', '>', now()))
            ->where(fn ($query) => $query->whereNull('vehicle_id')->orWhere('vehicle_id', $link->vehicle_id))
            ->orderBy('name')
            ->get();
    }

    private function plan(?string $type, ?string $name, ?string $phone, ?string $relation, ?string $reason, ?bool $idChecked): array
    {
        return [
            'type' => $type,
            'name' => $name,
            'phone' => $phone,
            'relation' => $relation,
            'reason' => $reason,
            'id_checked' => $idChecked,
        ];
    }

    private function hash(ParkingSession $session, string $code): string
    {
        return hash_hmac('sha256', $session->id.':'.$code, (string) config('app.key'));
    }

    private function clean(mixed $value): ?string
    {
        $text = trim((string) $value);

        return $text === '' ? null : Str::limit($text, 255, '');
    }

    private function fail(string $message, string $code, int $status, array $extra = []): HttpResponseException
    {
        return new HttpResponseException(response()->json(['message' => $message, 'code' => $code] + $extra, $status));
    }
}
