<?php

namespace App\Services;

use App\Enums\StaffPermission;
use App\Enums\UserRole;
use App\Mail\Notices;
use App\Models\ParkingLot;
use App\Models\ParkingSession;
use App\Models\ParkingSpot;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\Subscription;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Uygulama ici bildirimler.
 *
 * - Her bildirimin bir olay anahtari (dedupe_key) vardir; (kullanici, anahtar) ciftinin benzersiz olmasi
 *   ayni olay icin yinelenen bildirimi engeller.
 * - Bildirim hatalari ASLA asil islemi bozmaz: hata yakalanir, raporlanir ve islem devam eder.
 * - Metinlerdeki saatler Turkiye saatiyle gosterilir; ham zamanlar "data" icinde ISO 8601 olarak da yer alir.
 */
class NotificationService
{
    public const DISPLAY_TZ = 'Europe/Istanbul';

    private const REJECTION_REASONS = [
        'spot_reserved' => 'park yeri başka bir rezervasyona ayrılmış',
        'spot_subscription' => 'park yeri bir aboneye ayrılmış',
        'lot_closed' => 'otopark geçici olarak kapalı',
        'vehicle_busy' => 'araç başka bir rezervasyonda',
    ];

    private const PERIOD_LABELS = ['day' => 'günlük', 'week' => 'haftalık', 'month' => 'aylık'];

    // ---- musteri bildirimleri: rezervasyon ----------------------------------------------------------

    public function reservationConfirmed(Reservation $r): bool
    {
        return (bool) $this->safely(function () use ($r) {
            [$lot, $spot] = $this->place($r);

            return $this->deliver(
                (int) $r->user_id,
                'reservation.confirmed',
                'Rezervasyonunuz onaylandı',
                "{$lot} otoparkında {$spot} numaralı yer için rezervasyonunuz onaylandı. "
                    .$this->range($r).' QR kodunuzu rezervasyon ekranından gösterebilirsiniz.',
                $this->reservationData($r),
                "reservation:{$r->id}:confirmed",
            );
        });
    }

    public function reservationCancelled(Reservation $r, bool $byBusiness): bool
    {
        return (bool) $this->safely(function () use ($r, $byBusiness) {
            // Iptal edilmis rezervasyon icin okunmamis hatirlatma gecersizdir.
            DB::table('user_notifications')
                ->where('user_id', $r->user_id)
                ->where('type', 'reservation.reminder')
                ->where('dedupe_key', "reservation:{$r->id}:reminder")
                ->whereNull('read_at')
                ->delete();

            [$lot] = $this->place($r);

            $body = $byBusiness
                ? "{$lot} otoparkındaki rezervasyonunuz işletme tarafından iptal edildi."
                    .($r->cancel_reason ? " Gerekçe: {$r->cancel_reason}" : '')
                : "{$lot} otoparkındaki rezervasyonunuz iptal edildi.";

            return $this->deliver(
                (int) $r->user_id,
                'reservation.cancelled',
                'Rezervasyonunuz iptal edildi',
                $body,
                $this->reservationData($r) + ['cancelled_by' => $byBusiness ? 'business' : 'customer'],
                "reservation:{$r->id}:cancelled",
            );
        });
    }

    public function reservationExtended(Reservation $r): bool
    {
        return (bool) $this->safely(function () use ($r) {
            [$lot, $spot] = $this->place($r);

            return $this->deliver(
                (int) $r->user_id,
                'reservation.extended',
                'Rezervasyon süreniz uzatıldı',
                "{$lot} otoparkı, {$spot} numaralı yer: yeni bitiş zamanı {$this->at($r->ends_at)}. "
                    .'Ek ücret tahminidir; kesin ücret çıkışta gerçek süreye göre hesaplanır.',
                $this->reservationData($r),
                "reservation:{$r->id}:extended:{$r->ends_at->getTimestamp()}",
            );
        });
    }

    public function reservationReminder(Reservation $r): bool
    {
        return (bool) $this->safely(function () use ($r) {
            [$lot, $spot] = $this->place($r);

            return $this->deliver(
                (int) $r->user_id,
                'reservation.reminder',
                'Rezervasyonunuz yaklaşıyor',
                "Rezervasyonunuz 2 saat içinde başlıyor: {$lot} otoparkı, {$spot} numaralı yer, "
                    ."başlangıç {$this->at($r->starts_at)}. QR kodunuz rezervasyon ekranında hazır.",
                $this->reservationData($r),
                "reservation:{$r->id}:reminder",
            );
        });
    }

    public function reservationNoShow(Reservation $r): bool
    {
        return (bool) $this->safely(function () use ($r) {
            [$lot] = $this->place($r);

            return $this->deliver(
                (int) $r->user_id,
                'reservation.no_show',
                'Rezervasyonunuz için giriş yapılmadı',
                "{$lot} otoparkındaki {$this->at($r->starts_at)} rezervasyonunuz, tolerans süresi içinde giriş "
                    ."yapılmadığı için 'gelinmedi' olarak işaretlendi ve park yeri serbest bırakıldı.",
                $this->reservationData($r),
                "reservation:{$r->id}:no_show",
            );
        });
    }

    // ---- musteri bildirimleri: abonelik -------------------------------------------------------------

    public function subscriptionExpiring(Subscription $s): bool
    {
        return (bool) $this->safely(function () use ($s) {
            $lot = $this->lotName((int) $s->parking_lot_id);
            $period = self::PERIOD_LABELS[$s->period->value] ?? '';

            return $this->deliver(
                (int) $s->user_id,
                'subscription.expiring',
                'Aboneliğiniz yakında sona erecek',
                "{$lot} otoparkındaki {$period} aboneliğiniz {$this->at($s->ends_at)} tarihinde sona erecek.",
                $this->subscriptionData($s),
                "subscription:{$s->id}:expiring",
            );
        });
    }

    public function subscriptionExpired(Subscription $s): bool
    {
        return (bool) $this->safely(function () use ($s) {
            $lot = $this->lotName((int) $s->parking_lot_id);
            $period = self::PERIOD_LABELS[$s->period->value] ?? '';

            return $this->deliver(
                (int) $s->user_id,
                'subscription.expired',
                'Aboneliğiniz sona erdi',
                "{$lot} otoparkındaki {$period} aboneliğiniz {$this->at($s->ends_at)} tarihinde sona erdi. "
                    .'Devam etmek için işletmeyle iletişime geçebilirsiniz.',
                $this->subscriptionData($s),
                "subscription:{$s->id}:expired",
            );
        });
    }

    // ---- musteri bildirimleri: ucret ve odeme -------------------------------------------------------

    /** Yalnizca rezervasyonu veya aboneligi olan (musterisi bilinen) park islemleri icin. */
    public function sessionFee(ParkingSession $s): bool
    {
        return (bool) $this->safely(function () use ($s) {
            $userId = $this->customerIdForSession($s);

            if ($userId === null || $s->checkout_at === null) {
                return false;
            }

            $fee = (int) $s->checkout_fee_kurus;
            $lot = $this->lotName((int) $s->parking_lot_id);
            $duration = $this->duration((int) ($s->checkout_breakdown['duration_seconds'] ?? 0));
            $amount = Money::format($fee);

            return $this->deliver(
                $userId,
                'session.fee',
                'Park ücretiniz hesaplandı',
                $fee > 0
                    ? "{$lot} otoparkı için park ücretiniz hesaplandı: {$amount} (süre: {$duration})."
                    : "{$lot} otoparkı için park ücretiniz hesaplandı: {$amount} (süre: {$duration}); ödeme gerekmez.",
                ['parking_session_id' => $s->id, 'parking_lot_id' => $s->parking_lot_id, 'fee_kurus' => $fee],
                "session:{$s->id}:fee:{$s->checkout_at->getTimestamp()}",
            );
        });
    }

    public function paymentCreated(Payment $p): bool
    {
        return (bool) $this->safely(function () use ($p) {
            $session = ParkingSession::withoutGlobalScopes()->find($p->parking_session_id);
            $userId = $session !== null ? $this->customerIdForSession($session) : null;

            if ($userId === null) {
                return false;
            }

            $lot = $this->lotName((int) $p->parking_lot_id);
            $amount = Money::format((int) $p->amount_kurus);
            $method = $p->method->value === 'cash' ? 'nakit' : 'kart';
            $state = $p->status->value === 'paid' ? 'alındı' : 'beklemede';

            return $this->deliver(
                $userId,
                'payment.created',
                'Ödeme kaydı oluşturuldu',
                "{$lot} otoparkındaki park işleminiz için {$amount} tutarında {$method} ödeme kaydı oluşturuldu ({$state}).",
                [
                    'payment_id' => $p->id,
                    'parking_session_id' => $p->parking_session_id,
                    'amount_kurus' => (int) $p->amount_kurus,
                ],
                "payment:{$p->id}:created",
            );
        });
    }

    // ---- personel bildirimi -------------------------------------------------------------------------

    /**
     * Musteri uzatma istegi cakismadan reddedilince, otoparkin yoneticilerini ve atanmis giris-cikis
     * personelini uyarir. Kac kisiye yeni bildirim gittigini doner.
     */
    public function extensionRejected(Reservation $r, int $extraMinutes, int $maxExtraMinutes, string $reason): int
    {
        return (int) $this->safely(function () use ($r, $extraMinutes, $maxExtraMinutes, $reason) {
            [$lot, $spot] = $this->place($r);
            $why = self::REJECTION_REASONS[$reason] ?? 'çakışma';

            $body = "{$lot} otoparkı, {$spot} yeri: {$r->plate} plakalı aracın {$extraMinutes} dakikalık uzatma talebi "
                ."reddedildi ({$why}). En fazla {$maxExtraMinutes} dakika uzatılabilir. "
                .'Aracın çıkışı veya park yerinin değiştirilmesi gerekebilir.';

            $key = "reservation:{$r->id}:ext_rejected:{$r->ends_at->getTimestamp()}:{$extraMinutes}";
            $delivered = 0;

            foreach ($this->operatorIds((int) $r->business_id, (int) $r->parking_lot_id) as $userId) {
                $sent = $this->deliver(
                    (int) $userId,
                    'reservation.extension_rejected',
                    'Rezervasyon uzatma talebi reddedildi',
                    $body,
                    $this->reservationData($r) + [
                        'extra_minutes' => $extraMinutes,
                        'max_extra_minutes' => $maxExtraMinutes,
                        'reason' => $reason,
                    ],
                    $key,
                );

                $delivered += $sent ? 1 : 0;
            }

            return $delivered;
        });
    }

    // ---- ic yardimcilar -----------------------------------------------------------------------------

    /** Hicbir hata disari sizmaz; bildirim uretimi asil islemi bozamaz. */
    private function safely(callable $callback): mixed
    {
        try {
            return $callback();
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    protected function deliver(int $userId, string $type, string $title, string $body, array $data, string $key): bool
    {
        try {
            $preferences = app(NotificationPreferenceService::class);
            $category = $preferences->categoryOfType($type);
            $choice = $category !== null
                ? $preferences->resolve($userId, $category)
                : ['email' => false, 'in_app' => true];

            // Uygulama içi kapalıysa aynı olay için tek e-posta, yinelenme denetimi önbellekle yapılır.
            $first = $choice['in_app']
                ? $this->store($userId, $type, $title, $body, $data, $key)
                : Cache::add('notif-mail:'.$userId.':'.md5($key), 1, now()->addDays(7));

            if ($first && $choice['email'] && $category !== null) {
                $recipient = User::find($userId);

                if ($recipient !== null) {
                    app(MailNotifier::class)->send(
                        $recipient,
                        $category,
                        Notices::notification($recipient->name, $title, $body)
                    );
                }
            }

            return $first && $choice['in_app'];
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    /** true: yeni bildirim olustu. false: ayni olay icin zaten vardi. */
    protected function store(int $userId, string $type, string $title, string $body, array $data, string $key): bool
    {
        return DB::table('user_notifications')->insertOrIgnore([
            'user_id' => $userId,
            'type' => $type,
            'title' => $title,
            'body' => $body,
            'data' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'dedupe_key' => $key,
            'created_at' => now(),
        ]) === 1;
    }

    /** @return array<int, int> */
    private function operatorIds(int $businessId, int $lotId): array
    {
        return User::query()
            ->where('is_active', true)
            ->whereNotNull('activated_at')
            ->where('business_id', $businessId)
            ->where(function ($query) use ($lotId) {
                $query->where('role', UserRole::BusinessAdmin->value)
                    ->orWhere(function ($staff) use ($lotId) {
                        $staff->where('role', UserRole::Staff->value)
                            ->whereIn('id', DB::table('parking_lot_user')->where('parking_lot_id', $lotId)->select('user_id'))
                            ->whereIn('id', DB::table('staff_permissions')
                                ->where('permission', StaffPermission::VehicleEntryExit->value)
                                ->select('user_id'));
                    });
            })
            ->pluck('id')
            ->all();
    }

    private function customerIdForSession(ParkingSession $s): ?int
    {
        if ($s->reservation_id !== null) {
            $id = Reservation::withoutGlobalScopes()->whereKey($s->reservation_id)->value('user_id');

            if ($id !== null) {
                return (int) $id;
            }
        }

        if ($s->subscription_id !== null) {
            $id = Subscription::withoutGlobalScopes()->whereKey($s->subscription_id)->value('user_id');

            if ($id !== null) {
                return (int) $id;
            }
        }

        return null;
    }

    /** @return array{0: string, 1: string} otopark adi ve park yeri kodu */
    private function place(Reservation $r): array
    {
        return [
            $this->lotName((int) $r->parking_lot_id),
            (string) (ParkingSpot::withoutGlobalScopes()->whereKey($r->parking_spot_id)->value('code') ?? '-'),
        ];
    }

    private function lotName(int $lotId): string
    {
        return (string) (ParkingLot::withoutGlobalScopes()->whereKey($lotId)->value('name') ?? 'Otopark');
    }

    private function reservationData(Reservation $r): array
    {
        return [
            'reservation_id' => $r->id,
            'parking_lot_id' => $r->parking_lot_id,
            'starts_at' => $r->starts_at->toIso8601String(),
            'ends_at' => $r->ends_at->toIso8601String(),
        ];
    }

    private function subscriptionData(Subscription $s): array
    {
        return [
            'subscription_id' => $s->id,
            'parking_lot_id' => $s->parking_lot_id,
            'ends_at' => $s->ends_at->toIso8601String(),
        ];
    }

    private function range(Reservation $r): string
    {
        return "Başlangıç: {$this->at($r->starts_at)}, bitiş: {$this->at($r->ends_at)}.";
    }

    private function at(CarbonInterface $time): string
    {
        return $time->copy()->setTimezone(self::DISPLAY_TZ)->format('d.m.Y H:i');
    }

    private function duration(int $seconds): string
    {
        $minutes = intdiv($seconds, 60);
        $hours = intdiv($minutes, 60);

        return $hours > 0 ? "{$hours} sa ".($minutes % 60).' dk' : "{$minutes} dk";
    }
}
