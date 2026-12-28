<?php

namespace App\Services;

use App\Enums\ReservationStatus;
use App\Models\Reservation;
use App\Models\Subscription;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Zamana bagli bildirimler: rezervasyon hatirlatmasi ve abonelik uyarilari.
 * Komut tekrar tekrar calissa da ayni olay icin ikinci bildirim olusmaz (olay anahtari benzersizdir).
 */
class NotificationScheduler
{
    /** Hatirlatma, baslangictan bu kadar dakika once gonderilir. */
    public const REMINDER_MINUTES = 120;

    /** "Sona erdi" bildirimi yalnizca son bu kadar gun icinde bitmis abonelikler icin gonderilir. */
    public const EXPIRED_NOTICE_DAYS = 7;

    private const BATCH = 200;

    public function __construct(private NotificationService $notifications) {}

    /**
     * Yalnizca onayli rezervasyonlara ve yalnizca baslangictan en az REMINDER_MINUTES dakika once
     * yapilmis olanlara gonderilir (2 saatten kisa surede yapilan rezervasyona hatirlatma anlamsizdir).
     */
    public function sendReminders(): int
    {
        $sent = 0;
        $lastId = 0;

        do {
            $ids = Reservation::withoutGlobalScopes()
                ->where('status', ReservationStatus::Confirmed->value)
                ->where('id', '>', $lastId)
                ->where('starts_at', '>', now())
                ->where('starts_at', '<=', now()->addMinutes(self::REMINDER_MINUTES))
                ->whereRaw('created_at <= DATE_SUB(starts_at, INTERVAL '.self::REMINDER_MINUTES.' MINUTE)')
                ->whereNotExists($this->undelivered('reservations', 'reservation', 'reminder'))
                ->orderBy('id')
                ->limit(self::BATCH)
                ->pluck('id');

            foreach ($ids as $id) {
                $lastId = (int) $id;

                if ($this->remind((int) $id)) {
                    $sent++;
                }
            }
        } while ($ids->count() === self::BATCH);

        return $sent;
    }

    /** @return array{expiring: int, expired: int} */
    public function sendSubscriptionNotices(): array
    {
        return [
            'expiring' => $this->sendExpiring(),
            'expired' => $this->sendExpired(),
        ];
    }

    private function remind(int $id): bool
    {
        return DB::transaction(function () use ($id) {
            // Satir kilitlenip durum yeniden kontrol edilir: ayni anda iptal edildiyse hatirlatma gonderilmez.
            $reservation = Reservation::withoutGlobalScopes()->lockForUpdate()->find($id);

            if ($reservation === null
                || $reservation->status !== ReservationStatus::Confirmed
                || $reservation->starts_at->lte(now())) {
                return false;
            }

            return $this->notifications->reservationReminder($reservation);
        });
    }

    /** Gunluk: 3 saat, haftalik: 2 gun, aylik: 3 gun kala. */
    private function sendExpiring(): int
    {
        $sent = 0;
        $lastId = 0;

        do {
            $rows = Subscription::withoutGlobalScopes()
                ->whereNull('cancelled_at')
                ->where('id', '>', $lastId)
                ->where('starts_at', '<=', now())
                ->where('ends_at', '>', now())
                ->where(function ($query) {
                    $query->where(fn ($d) => $d->where('period', 'day')->where('ends_at', '<=', now()->addHours(3)))
                        ->orWhere(fn ($w) => $w->where('period', 'week')->where('ends_at', '<=', now()->addDays(2)))
                        ->orWhere(fn ($m) => $m->where('period', 'month')->where('ends_at', '<=', now()->addDays(3)));
                })
                ->whereNotExists($this->undelivered('subscriptions', 'subscription', 'expiring'))
                ->orderBy('id')
                ->limit(self::BATCH)
                ->get();

            foreach ($rows as $subscription) {
                $lastId = (int) $subscription->id;

                if ($this->notifications->subscriptionExpiring($subscription)) {
                    $sent++;
                }
            }
        } while ($rows->count() === self::BATCH);

        return $sent;
    }

    private function sendExpired(): int
    {
        $sent = 0;
        $lastId = 0;

        do {
            $rows = Subscription::withoutGlobalScopes()
                ->whereNull('cancelled_at')
                ->where('id', '>', $lastId)
                ->where('ends_at', '<=', now())
                ->where('ends_at', '>', now()->subDays(self::EXPIRED_NOTICE_DAYS))
                ->whereNotExists($this->undelivered('subscriptions', 'subscription', 'expired'))
                ->orderBy('id')
                ->limit(self::BATCH)
                ->get();

            foreach ($rows as $subscription) {
                $lastId = (int) $subscription->id;

                if ($this->notifications->subscriptionExpired($subscription)) {
                    $sent++;
                }
            }
        } while ($rows->count() === self::BATCH);

        return $sent;
    }

    /** Bu olay icin kullaniciya henuz bildirim gonderilmemis kayitlari secmek icin alt sorgu. */
    private function undelivered(string $table, string $prefix, string $event): Closure
    {
        return function ($query) use ($table, $prefix, $event) {
            $query->select(DB::raw(1))
                ->from('user_notifications')
                ->whereColumn('user_notifications.user_id', "{$table}.user_id")
                ->whereRaw("user_notifications.dedupe_key = CONCAT('{$prefix}:', {$table}.id, ':{$event}')");
        };
    }
}
