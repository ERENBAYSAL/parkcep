<?php

namespace App\Services;

use App\Enums\ParkingLotStatus;
use App\Enums\ParkingSpotStatus;
use App\Enums\PaymentStatus;
use App\Enums\ReservationStatus;
use App\Enums\SessionStatus;
use App\Models\AuditLog;
use App\Models\ParkingLot;
use App\Models\ParkingSession;
use App\Models\ParkingSpot;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\Subscription;
use App\Models\Tariff;
use App\Models\User;
use App\Services\Pricing\FeeCalculator;
use App\Services\Pricing\TariffTerms;
use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Arac giris-cikis is kurallarinin tek merkezi.
 *
 * Kilit sirasi (kilitlenme dongusunu onlemek icin her yerde ayni): park yeri -> abonelik/islem/rezervasyon -> odeme.
 * Ek olarak veritabani benzersiz indeksleri (active_spot_id, active_plate) son savunma hattidir.
 *
 * Ucret: giriste gecerli tarife kurallariyla birlikte islemde saklanir; tarife sonradan degisse de
 * calisan islemin ucreti degismez. Cikistan once "checkout" ucreti CHECKOUT_WINDOW_MINUTES boyunca kilitler;
 * odeme bu tutar uzerinden alinir, sure icinde cikis yapilirsa nihai ucret kilitli tutardir.
 *
 * Abonelik: plakanin giris aninda gecerli aboneligi varsa otomatik uygulanir. Abonelik kapsami
 * bitisine (veya iptal anina) kadar kalis bedelsizdir; kapsam disindaki sure, yeni bir kalis gibi normal
 * tarifeyle (ucretsiz sure ve gunluk ust limit dahil) ucretlenir. Abonelik bitmis olsa bile cikis engellenmez.
 */
class ParkingSessionService
{
    /** Rezervasyonsuz giriste, bu sure icinde baslayacak rezervasyonu olan yer secilemez. */
    public const WALK_IN_BUFFER_MINUTES = 60;

    public function __construct(
        private QrCodeService $qr,
        private ReservationService $reservations,
        private TariffService $tariffs,
        private FeeCalculator $calculator,
        private SubscriptionService $subscriptions,
        private CampaignService $campaigns,
    ) {}

    /**
     * Rezervasyonsuz giris icin su an secilebilecek park yerleri.
     * $forSubscribers: rezervasyonsuz kabul kapali olsa bile abone girisi icin aday yerleri listeler.
     */
    public function walkInSpots(ParkingLot $lot, bool $forSubscribers = false): Collection
    {
        if (! $forSubscribers && ! $lot->allow_walk_ins) {
            return collect();
        }

        $blocked = $this->reservations->blocking()
            ->where('parking_lot_id', $lot->id)
            ->where('starts_at', '<', now()->addMinutes(self::WALK_IN_BUFFER_MINUTES))
            ->where('ends_at', '>', now())
            ->pluck('parking_spot_id')
            ->all();

        $assigned = Subscription::blockingFixedSpots($lot->id, now(), now()->addMinutes(self::WALK_IN_BUFFER_MINUTES))
            ->pluck('parking_spot_id')
            ->all();

        $excluded = array_values(array_unique(array_merge($blocked, $assigned)));

        return ParkingSpot::withoutGlobalScopes()
            ->where('parking_lot_id', $lot->id)
            ->where('status', ParkingSpotStatus::Available->value)
            ->whereNotIn('id', $excluded)
            ->orderBy('code')
            ->get();
    }

    /**
     * Rezervasyonlu giris. Normalde $code (QR) ile; musteri QR gosteremiyorsa $waivedReservationId ile yapilir.
     * QR'siz giris denetim kaydina ayrica yazilir.
     */
    public function enterWithReservation(
        User $staff,
        ParkingLot $lot,
        ?string $code,
        string $plate,
        ?int $waivedReservationId = null,
    ): ParkingSession {
        // TenantScope: baska isletmenin rezervasyonu bulunamaz.
        $verify = fn (): array => $waivedReservationId !== null
            ? $this->qr->verifyReservation($lot, Reservation::find($waivedReservationId), $plate)
            : $this->qr->verify($lot, (string) $code, $plate);

        $this->assertLotOpen($lot);
        $tariff = $this->requireTariff($lot);

        $check = $verify();

        if (! $check['valid']) {
            throw $this->fail($check['message'], (string) $check['reason'], 422);
        }

        $spotId = (int) $check['reservation']->parking_spot_id;
        $reservationId = (int) $check['reservation']->id;

        return $this->guarded(fn () => DB::transaction(function () use (
            $staff, $lot, $verify, $waivedReservationId, $plate, $tariff, $spotId, $reservationId
        ) {
            // Islemin ilk ifadesi kilitli okuma: sonraki okumalar en guncel kayitlari gorur.
            $spot = ParkingSpot::withoutGlobalScopes()->whereKey($spotId)->lockForUpdate()->first();

            $recheck = $verify();

            if (! $recheck['valid'] || (int) $recheck['reservation']->id !== $reservationId) {
                throw $this->fail($recheck['message'], (string) ($recheck['reason'] ?? 'invalid_code'), 422);
            }

            $reservation = Reservation::withoutGlobalScopes()->lockForUpdate()->find($reservationId);

            if ($reservation->status !== ReservationStatus::Confirmed) {
                throw $this->fail('QR kod daha once kullanilmis veya gecersiz.', 'used', 422);
            }

            if ($spot === null || $spot->status === ParkingSpotStatus::OutOfService) {
                throw $this->fail(
                    'Rezervasyondaki park yeri hizmet disi. Rezervasyonu iptal edip musteriyi yonlendirin.',
                    'spot_unavailable',
                    409
                );
            }

            $this->assertSpotFree($spot, 'Rezervasyondaki park yeri su an dolu.');
            $this->assertPlateFree($lot, $plate);

            // Plakanin gecerli aboneligi varsa rezervasyonla gelse bile abonelik kapsami uygulanir.
            $subscription = $this->subscriptions->activeFor($lot->id, $plate, true);

            $session = $this->openSession($staff, $lot, $spot, $plate, $tariff, $reservation, $subscription);

            if ($waivedReservationId !== null) {
                AuditLog::record('session.entry_without_qr', $session, [
                    'reservation_id' => $reservationId,
                    'plate' => $plate,
                ], $lot->business_id, $staff);
            }

            return $session;
        }));
    }

    /**
     * Rezervasyonsuz giris. Plakanin su an gecerli aboneligi varsa abone girisi olarak islenir
     * (rezervasyonsuz kabul kapali olsa bile); yoksa normal rezervasyonsuz giris kurallari uygulanir.
     */
    public function enterWalkIn(User $staff, ParkingLot $lot, ?int $spotId, string $plate): ParkingSession
    {
        $this->assertLotOpen($lot);
        $tariff = $this->requireTariff($lot);

        $subscription = $this->subscriptions->activeFor($lot->id, $plate);

        if ($subscription !== null) {
            return $this->enterSubscriber($staff, $lot, $subscription, $spotId, $plate, $tariff);
        }

        if ($spotId === null) {
            throw ValidationException::withMessages([
                'spot_id' => ['Park yeri secimi zorunludur; bu plakanin su an gecerli bir aboneligi yok.'],
            ]);
        }

        if (! $lot->allow_walk_ins) {
            throw $this->fail('Bu otopark rezervasyonsuz arac kabul etmiyor.', 'walk_ins_disabled', 409);
        }

        return $this->guarded(fn () => DB::transaction(function () use ($staff, $lot, $spotId, $plate, $tariff) {
            $spot = ParkingSpot::withoutGlobalScopes()
                ->where('parking_lot_id', $lot->id)
                ->whereKey($spotId)
                ->lockForUpdate()
                ->first();

            if ($spot === null) {
                throw ValidationException::withMessages(['spot_id' => ['Park yeri bulunamadi.']]);
            }

            // Son onayda uygunluk yeniden kontrol edilir: dolu, rezerve, hizmet disi veya atanmis yer secilemez.
            if ($spot->status !== ParkingSpotStatus::Available) {
                throw $this->fail('Secilen park yeri su an musait degil.', 'spot_unavailable', 409);
            }

            $this->assertSpotFree($spot, 'Secilen park yeri su an dolu.');

            if ($this->spotReservedSoon($spot)) {
                throw $this->fail(
                    'Park yeri yakinda baslayacak bir rezervasyon icin ayrilmis.',
                    'spot_reserved',
                    409
                );
            }

            if ($this->spotAssignedToSubscriber($lot, $spot)) {
                throw $this->fail('Park yeri bir abonelik icin ayrilmis.', 'spot_assigned', 409);
            }

            $this->assertPlateFree($lot, $plate);
            $this->assertNoOwnReservation($lot, $plate);

            return $this->openSession($staff, $lot, $spot, $plate, $tariff, null, null);
        }));
    }

    /** Cikis ucretini hesaplar ve CHECKOUT_WINDOW_MINUTES boyunca kilitler. */
    public function checkout(User $staff, ParkingSession $session): ParkingSession
    {
        return DB::transaction(function () use ($staff, $session) {
            $fresh = ParkingSession::withoutGlobalScopes()->lockForUpdate()->find($session->id);

            $this->assertActive($fresh);

            $hasPayment = Payment::withoutGlobalScopes()
                ->where('parking_session_id', $fresh->id)
                ->whereIn('status', [PaymentStatus::Pending->value, PaymentStatus::Paid->value])
                ->exists();

            if ($hasPayment) {
                // Odeme kaydi varken kilitli tutar degistirilmez.
                if ($fresh->checkoutQuoteValid()) {
                    return $fresh;
                }

                throw $this->fail(
                    'Bu islem icin odeme kaydi var ve fiyat suresi doldu. Odeme kaydini iptal edip ucreti yeniden hesaplayin.',
                    'payment_exists',
                    409
                );
            }

            $calc = $this->computeFee($fresh, now());

            $fresh->forceFill([
                'checkout_at' => now(),
                'checkout_fee_kurus' => $calc['total_kurus'],
                'checkout_breakdown' => $calc,
            ])->save();

            AuditLog::record('session.checkout', $fresh, [
                'fee_kurus' => $calc['total_kurus'],
                'duration_seconds' => $calc['duration_seconds'],
                'subscription_id' => $fresh->subscription_id,
            ], $fresh->business_id, $staff);

            return $fresh;
        });
    }

    public function exitVehicle(User $staff, ParkingSession $session): ParkingSession
    {
        return DB::transaction(function () use ($staff, $session) {
            // Kilit sirasi: park yeri -> islem -> rezervasyon.
            $spot = ParkingSpot::withoutGlobalScopes()->whereKey($session->parking_spot_id)->lockForUpdate()->first();
            $fresh = ParkingSession::withoutGlobalScopes()->lockForUpdate()->find($session->id);

            $this->assertActive($fresh);

            $now = now();
            $useQuote = $fresh->checkoutQuoteValid();

            if ($useQuote) {
                $fee = (int) $fresh->checkout_fee_kurus;
                $breakdown = $fresh->checkout_breakdown;
                $billedUntil = $fresh->checkout_at;
            } else {
                $calc = $this->computeFee($fresh, $now);
                $fee = $calc['total_kurus'];
                $breakdown = $calc;
                $billedUntil = $now;
            }

            $payment = null;

            if ($fee > 0) {
                $payment = Payment::withoutGlobalScopes()
                    ->where('parking_session_id', $fresh->id)
                    ->whereIn('status', [PaymentStatus::Pending->value, PaymentStatus::Paid->value])
                    ->first();

                $due = ['fee_kurus' => $fee, 'formatted' => Money::format($fee), 'quote_used' => $useQuote];

                if ($payment === null) {
                    throw $this->fail('Odeme kaydi olmadan cikis tamamlanamaz.', 'payment_required', 409, $due);
                }

                if ($payment->status === PaymentStatus::Pending) {
                    throw $this->fail(
                        'Odeme kaydi beklemede; cikis icin odemenin alinmis olmasi gerekir.',
                        'payment_pending',
                        409,
                        $due
                    );
                }

                if ((int) $payment->amount_kurus < $fee) {
                    throw $this->fail(
                        'Odenen tutar guncel ucreti karsilamiyor.',
                        'payment_insufficient',
                        409,
                        $due + ['paid_kurus' => (int) $payment->amount_kurus]
                    );
                }
            }

            $fresh->forceFill([
                'status' => SessionStatus::Completed,
                'exit_at' => $now,
                'exit_by_id' => $staff->id,
                'duration_seconds' => max(0, $now->getTimestamp() - $fresh->entry_at->getTimestamp()),
                'fee_kurus' => $fee,
                'billed_until' => $billedUntil,
                'fee_breakdown' => $breakdown,
                'campaign_id' => $breakdown['campaign']['id'] ?? null,
                'discount_kurus' => $breakdown['campaign']['discount_kurus'] ?? 0,
                'active_spot_id' => null,
                'active_plate' => null,
            ])->save();

            if ($spot !== null) {
                $spot->status = ParkingSpotStatus::Available;
                $spot->save();
            }

            if ($fresh->reservation_id !== null) {
                $reservation = Reservation::withoutGlobalScopes()->lockForUpdate()->find($fresh->reservation_id);

                if ($reservation !== null && $reservation->status === ReservationStatus::InProgress) {
                    $reservation->forceFill(['status' => ReservationStatus::Completed])->save();
                }
            }

            AuditLog::record('session.exit', $fresh, [
                'parking_lot_id' => $fresh->parking_lot_id,
                'plate' => $fresh->plate,
                'fee_kurus' => $fee,
                'duration_seconds' => $fresh->duration_seconds,
                'quote_used' => $useQuote,
                'payment_id' => $payment?->id,
                'subscription_id' => $fresh->subscription_id,
            ], $fresh->business_id, $staff);

            return $fresh;
        });
    }

    /**
     * Abone girisi. Sabit yer aboneliginde atanmis yer kullanilir ($spotId verilirse eslesmeli),
     * genel kullanimda yer secilmelidir. Rezervasyonsuz kabul ayari bu yolu etkilemez.
     */
    private function enterSubscriber(
        User $staff,
        ParkingLot $lot,
        Subscription $found,
        ?int $spotId,
        string $plate,
        Tariff $tariff,
    ): ParkingSession {
        $fixed = $found->parking_spot_id !== null;

        if ($fixed) {
            if ($spotId !== null && $spotId !== (int) $found->parking_spot_id) {
                throw ValidationException::withMessages([
                    'spot_id' => ['Sabit yer aboneliginde yalnizca atanmis park yeri kullanilabilir.'],
                ]);
            }

            $targetSpotId = (int) $found->parking_spot_id;
        } else {
            if ($spotId === null) {
                throw ValidationException::withMessages([
                    'spot_id' => ['Genel kullanim aboneliginde park yeri secilmelidir.'],
                ]);
            }

            $targetSpotId = $spotId;
        }

        return $this->guarded(fn () => DB::transaction(function () use ($staff, $lot, $found, $plate, $tariff, $fixed, $targetSpotId) {
            // Islemin ilk ifadesi kilitli okuma. Kilit sirasi: park yeri -> abonelik.
            $spot = ParkingSpot::withoutGlobalScopes()
                ->where('parking_lot_id', $lot->id)
                ->whereKey($targetSpotId)
                ->lockForUpdate()
                ->first();

            if ($spot === null) {
                throw ValidationException::withMessages(['spot_id' => ['Park yeri bulunamadi.']]);
            }

            $subscription = Subscription::withoutGlobalScopes()->lockForUpdate()->find($found->id);

            if ($subscription === null || ! $subscription->isActiveNow()) {
                throw $this->fail('Abonelik artik gecerli degil.', 'subscription_inactive', 422);
            }

            if ($spot->status !== ParkingSpotStatus::Available) {
                throw $this->fail('Park yeri su an musait degil.', 'spot_unavailable', 409);
            }

            $this->assertSpotFree($spot, 'Park yeri su an dolu.');

            if (! $fixed) {
                if ($this->spotReservedSoon($spot)) {
                    throw $this->fail(
                        'Park yeri yakinda baslayacak bir rezervasyon icin ayrilmis.',
                        'spot_reserved',
                        409
                    );
                }

                if ($this->spotAssignedToSubscriber($lot, $spot)) {
                    throw $this->fail('Park yeri baska bir abonelik icin ayrilmis.', 'spot_assigned', 409);
                }
            }

            $this->assertPlateFree($lot, $plate);
            $this->assertNoOwnReservation($lot, $plate);

            return $this->openSession($staff, $lot, $spot, $plate, $tariff, null, $subscription);
        }));
    }

    private function openSession(
        User $staff,
        ParkingLot $lot,
        ParkingSpot $spot,
        string $plate,
        Tariff $tariff,
        ?Reservation $reservation,
        ?Subscription $subscription,
    ): ParkingSession {
        $session = new ParkingSession;
        $session->forceFill([
            'business_id' => $lot->business_id,
            'parking_lot_id' => $lot->id,
            'parking_spot_id' => $spot->id,
            'reservation_id' => $reservation?->id,
            'subscription_id' => $subscription?->id,
            'subscription_covered_until' => $subscription?->ends_at,
            'plate' => $plate,
            'tariff_id' => $tariff->id,
            'tariff_terms' => $tariff->terms()->toArray(),
            'campaign_offers' => $subscription !== null
                ? null
                : ($this->campaigns->offersAt($lot->id, now(), $reservation !== null ? 'reservation' : 'walk_in') ?: null),
            'status' => SessionStatus::Active,
            'entry_at' => now(),
            'entry_by_id' => $staff->id,
            'active_spot_id' => $spot->id,
            'active_plate' => $plate,
        ])->save();

        $spot->status = ParkingSpotStatus::Occupied;
        $spot->save();

        if ($reservation !== null) {
            $reservation->forceFill([
                'status' => ReservationStatus::InProgress,
                'qr_used_at' => now(),
            ])->save();
        }

        AuditLog::record('session.entry', $session, [
            'parking_lot_id' => $lot->id,
            'parking_spot_id' => $spot->id,
            'plate' => $plate,
            'reservation_id' => $reservation?->id,
            'subscription_id' => $subscription?->id,
            'walk_in' => $reservation === null && $subscription === null,
            'tariff_id' => $tariff->id,
        ], $lot->business_id, $staff);

        return $session;
    }

    /**
     * Bir andaki ucret. Abonelikli islemde yalnizca abonelik kapsami disindaki sure ucretlenir.
     * Donus degeri FeeCalculator ciktisidir; abonelikliyse "subscription", kampanyaliysa "campaign" ayrintisi eklenir.
     */
    private function computeFee(ParkingSession $session, CarbonInterface $at): array
    {
        $terms = TariffTerms::fromArray($session->tariff_terms);
        $coveredUntil = $this->coveredUntil($session);

        if ($coveredUntil === null) {
            return $this->campaigns->apply(
                $this->calculator->between($terms, $session->entry_at, $at),
                $session->campaign_offers,
            );
        }

        $billingStart = $coveredUntil->gt($session->entry_at) ? $coveredUntil : $session->entry_at;
        $excess = max(0, $at->getTimestamp() - $billingStart->getTimestamp());
        $total = max(0, $at->getTimestamp() - $session->entry_at->getTimestamp());

        $calc = $this->calculator->calculate($terms, $excess);
        $calc['subscription'] = [
            'id' => $session->subscription_id,
            'covered_until' => $coveredUntil->toIso8601String(),
            'covered_seconds' => $total - $excess,
            'excess_seconds' => $excess,
        ];

        return $calc;
    }

    /** Abonelik kapsaminin bittigi an: giristeki abonelik bitisi veya (daha erkense) iptal ani. */
    private function coveredUntil(ParkingSession $session): ?CarbonInterface
    {
        if ($session->subscription_id === null || $session->subscription_covered_until === null) {
            return null;
        }

        $until = $session->subscription_covered_until;

        $subscription = Subscription::withoutGlobalScopes()->find($session->subscription_id);

        if ($subscription !== null && $subscription->cancelled_at !== null && $subscription->cancelled_at->lt($until)) {
            $until = $subscription->cancelled_at;
        }

        return $until;
    }

    private function spotReservedSoon(ParkingSpot $spot): bool
    {
        return $this->reservations->blocking()
            ->where('parking_spot_id', $spot->id)
            ->where('starts_at', '<', now()->addMinutes(self::WALK_IN_BUFFER_MINUTES))
            ->where('ends_at', '>', now())
            ->exists();
    }

    private function spotAssignedToSubscriber(ParkingLot $lot, ParkingSpot $spot): bool
    {
        return Subscription::blockingFixedSpots($lot->id, now(), now()->addMinutes(self::WALK_IN_BUFFER_MINUTES))
            ->where('parking_spot_id', $spot->id)
            ->exists();
    }

    private function assertLotOpen(ParkingLot $lot): void
    {
        if ($lot->status !== ParkingLotStatus::Active) {
            throw $this->fail('Otopark aktif degil.', 'lot_inactive', 409);
        }

        if ($this->reservations->isLotClosed($lot->id, now(), now()->addMinute())) {
            throw $this->fail('Otopark su an gecici olarak kapali.', 'lot_closed', 409);
        }

        app(WorkingHoursService::class)->assertOpenNow($lot);
    }

    private function requireTariff(ParkingLot $lot): Tariff
    {
        $tariff = $this->tariffs->effectiveAt($lot->id, now());

        if ($tariff === null) {
            throw $this->fail('Tarife tanimli olmadan giris yapilamaz.', 'tariff_missing', 409);
        }

        return $tariff;
    }

    private function assertSpotFree(ParkingSpot $spot, string $message): void
    {
        $occupied = $spot->status === ParkingSpotStatus::Occupied
            || ParkingSession::withoutGlobalScopes()->where('active_spot_id', $spot->id)->exists();

        if ($occupied) {
            throw $this->fail($message, 'spot_occupied', 409);
        }
    }

    private function assertPlateFree(ParkingLot $lot, string $plate): void
    {
        $inside = ParkingSession::withoutGlobalScopes()
            ->where('business_id', $lot->business_id)
            ->where('active_plate', $plate)
            ->exists();

        if ($inside) {
            throw $this->fail('Bu plakali arac zaten iceride.', 'vehicle_already_inside', 409);
        }
    }

    /** Rezervasyon saati gelmis aracin rezervasyonsuz alinmasi, rezervasyonun bos yere no-show olmasina yol acar. */
    private function assertNoOwnReservation(ParkingLot $lot, string $plate): void
    {
        $exists = Reservation::withoutGlobalScopes()
            ->where('parking_lot_id', $lot->id)
            ->where('plate', $plate)
            ->where('status', ReservationStatus::Confirmed->value)
            ->where('starts_at', '<=', now()->addMinutes(QrCodeService::EARLY_ENTRY_MINUTES))
            ->where('starts_at', '>=', now()->subMinutes($lot->grace_minutes))
            ->exists();

        if ($exists) {
            throw $this->fail(
                'Bu plakanin gecerli bir rezervasyonu var; QR kod ile giris yapin.',
                'has_reservation',
                409
            );
        }
    }

    private function assertActive(?ParkingSession $session): void
    {
        if ($session === null || $session->status !== SessionStatus::Active) {
            throw $this->fail('Bu park islemi zaten tamamlanmis.', 'session_completed', 409);
        }
    }

    /** Es zamanli isteklerde veritabani benzersiz indeksi devreye girerse temiz bir hata doner. */
    private function guarded(callable $callback): mixed
    {
        try {
            return $callback();
        } catch (QueryException $e) {
            if ($e->getCode() !== '23000') {
                throw $e;
            }

            throw $this->fail('Arac veya park yeri baska bir islemde kullaniliyor.', 'concurrent_entry', 409);
        }
    }

    private function fail(string $message, string $code, int $status, array $extra = []): HttpResponseException
    {
        return new HttpResponseException(response()->json(['message' => $message, 'code' => $code] + $extra, $status));
    }
}
