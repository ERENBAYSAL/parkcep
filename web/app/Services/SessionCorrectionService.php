<?php

namespace App\Services;

use App\Enums\PaymentStatus;
use App\Enums\SessionStatus;
use App\Models\AuditLog;
use App\Models\ParkingSession;
use App\Models\Payment;
use App\Models\PaymentAdjustment;
use App\Models\SessionCorrection;
use App\Models\User;
use App\Services\Pricing\FeeCalculator;
use App\Services\Pricing\TariffTerms;
use App\Support\Money;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Tamamlanmis park islemlerinin duzeltilmesi.
 *
 * ILKE: asil islem ve odeme satirlari HIC degistirilmez. Her duzeltme ayri, silinemez bir kayit ve (para farki
 * varsa) isaretli "para defteri" satirlaridir. Bir islemin bugun gecerli degerleri = ham kayit + duzeltmeler sirayla.
 *
 * Ucret her zaman islemin GIRISTE kopyalanan tarifesiyle (tariff_terms) hesaplanir; sonradan eklenen tarife etkilemez.
 * Para farki (iade/ek tahsilat) yalnizca KAYIT altina alinir; gercek para hareketi yapilmaz.
 */
class SessionCorrectionService
{
    public const MAX_FEE_KURUS = 100000000;

    public function __construct(private FeeCalculator $calculator, private CampaignService $campaigns) {}

    /** "+5,00 TL", "-30,00 TL", "0,00 TL" */
    public static function signed(int $kurus): string
    {
        return ($kurus > 0 ? '+' : '').Money::formatSigned($kurus);
    }

    /** Ham kayit + onceki duzeltmelerin sonucu: bugun gecerli degerler. */
    public function stateOf(ParkingSession $session): array
    {
        $payment = Payment::withoutGlobalScopes()
            ->where('parking_session_id', $session->id)
            ->where('status', PaymentStatus::Paid->value)
            ->first();

        $state = [
            'entry_at' => $session->entry_at,
            'exit_at' => $session->exit_at,
            'duration_seconds' => (int) $session->duration_seconds,
            'fee_kurus' => (int) $session->fee_kurus,
            'payment_id' => $payment?->id,
            'payment_amount_kurus' => $payment ? (int) $payment->amount_kurus : 0,
            'payment_method' => $payment?->method->value,
        ];

        $corrections = SessionCorrection::withoutGlobalScopes()
            ->where('parking_session_id', $session->id)
            ->orderBy('id')
            ->get();

        foreach ($corrections as $correction) {
            if ($correction->type === SessionCorrection::TYPE_TIMES) {
                $state['entry_at'] = Carbon::parse($correction->after['entry_at']);
                $state['exit_at'] = Carbon::parse($correction->after['exit_at']);
                $state['duration_seconds'] = (int) $correction->after['duration_seconds'];
                $state['fee_kurus'] = (int) $correction->after['fee_kurus'];
            } elseif ($correction->type === SessionCorrection::TYPE_FEE) {
                $state['fee_kurus'] = (int) $correction->after['fee_kurus'];
            } elseif ($correction->type === SessionCorrection::TYPE_PAYMENT_METHOD) {
                $state['payment_method'] = $correction->after['method'];
            }
        }

        $state['corrections_count'] = $corrections->count();

        return $state;
    }

    /** API ciktisi icin gecerli degerler. */
    public function present(array $state): array
    {
        return [
            'entry_at' => $state['entry_at']?->toIso8601String(),
            'exit_at' => $state['exit_at']?->toIso8601String(),
            'duration_minutes' => intdiv($state['duration_seconds'], 60),
            'fee_kurus' => $state['fee_kurus'],
            'fee_formatted' => Money::format($state['fee_kurus']),
            'payment_method' => $state['payment_method'],
            'payment_amount_kurus' => $state['payment_amount_kurus'],
            'corrections_count' => $state['corrections_count'],
        ];
    }

    /**
     * Duzeltmeyi uygular (dry_run ise yalnizca sonucu hesaplar, hicbir sey yazmaz).
     *
     * @return array{correction: ?SessionCorrection, preview: array, state: array}
     */
    public function execute(User $admin, ParkingSession $session, array $data, bool $dryRun): array
    {
        return DB::transaction(function () use ($admin, $session, $data, $dryRun) {
            $locked = ParkingSession::withoutGlobalScopes()->whereKey($session->id)->lockForUpdate()->first();

            if ($locked === null || $locked->status !== SessionStatus::Completed) {
                throw $this->fail('Yalnizca tamamlanmis islemler duzeltilebilir.', 'session_not_completed', 409);
            }

            Payment::withoutGlobalScopes()->where('parking_session_id', $locked->id)->lockForUpdate()->get();

            $state = $this->stateOf($locked);
            $plan = $this->plan($locked, $state, $data);
            $preview = $this->previewOf($plan);

            if ($dryRun) {
                return ['correction' => null, 'preview' => $preview, 'state' => $this->present($state)];
            }

            $adjustments = $plan['moves'];
            $settlement = null;

            if ($plan['delta'] !== 0) {
                $settlement = $data['settlement_method'] ?? null;

                if ($settlement === null) {
                    throw ValidationException::withMessages([
                        'settlement_method' => ['Ucret farki icin tahsilat veya iade yontemini secin.'],
                    ]);
                }

                $adjustments = [['method' => $settlement, 'amount' => $plan['delta']]];
            }

            $reason = trim((string) $data['reason']);

            $correction = SessionCorrection::forceCreate([
                'business_id' => $locked->business_id,
                'parking_lot_id' => $locked->parking_lot_id,
                'parking_session_id' => $locked->id,
                'type' => $plan['type'],
                'reason' => $reason,
                'before' => $plan['before'],
                'after' => $plan['after'],
                'fee_before_kurus' => $plan['fee_before'],
                'fee_after_kurus' => $plan['fee_after'],
                'delta_kurus' => $plan['delta'],
                'settlement_method' => $settlement,
                'created_by_id' => $admin->id,
            ]);

            foreach ($adjustments as $adjustment) {
                PaymentAdjustment::forceCreate([
                    'business_id' => $locked->business_id,
                    'parking_lot_id' => $locked->parking_lot_id,
                    'parking_session_id' => $locked->id,
                    'session_correction_id' => $correction->id,
                    'method' => $adjustment['method'],
                    'amount_kurus' => $adjustment['amount'],
                    'reason' => $reason,
                    'created_by_id' => $admin->id,
                ]);
            }

            AuditLog::record('session.corrected', $locked, [
                'correction_id' => $correction->id,
                'type' => $plan['type'],
                'reason' => $reason,
                'fee_before_kurus' => $plan['fee_before'],
                'fee_after_kurus' => $plan['fee_after'],
                'delta_kurus' => $plan['delta'],
                'settlement_method' => $settlement,
            ], $locked->business_id, $admin);

            return [
                'correction' => $correction->load('createdBy'),
                'preview' => $preview,
                'state' => $this->present($this->stateOf($locked)),
            ];
        });
    }

    /** @return array{type: string, before: array, after: array, fee_before: ?int, fee_after: ?int, delta: int, moves: array} */
    private function plan(ParkingSession $session, array $state, array $data): array
    {
        return match ($data['type']) {
            SessionCorrection::TYPE_TIMES => $this->planTimes($session, $state, $data),
            SessionCorrection::TYPE_FEE => $this->planFee($state, $data),
            default => $this->planPaymentMethod($state, $data),
        };
    }

    private function planTimes(ParkingSession $session, array $state, array $data): array
    {
        if ($session->subscription_id !== null) {
            throw $this->fail(
                'Abonelikli islemlerde sure duzeltmesi yapilamaz; ucret duzeltmesini kullanin.',
                'subscription_session',
                409
            );
        }

        $currentEntry = Carbon::instance($state['entry_at']);
        $currentExit = Carbon::instance($state['exit_at']);

        $entry = isset($data['entry_at']) ? $this->minute($data['entry_at']) : $currentEntry->copy();
        $exit = isset($data['exit_at']) ? $this->minute($data['exit_at']) : $currentExit->copy();

        // Girilen zaman mevcut degerle ayni dakikadaysa mevcut (saniyeli) deger korunur: istemeden kayma olmaz.
        if ($entry->equalTo($currentEntry->copy()->startOfMinute())) {
            $entry = $currentEntry->copy();
        }

        if ($exit->equalTo($currentExit->copy()->startOfMinute())) {
            $exit = $currentExit->copy();
        }

        if ($entry->gt(now()) || $exit->gt(now())) {
            throw ValidationException::withMessages(['exit_at' => ['Gelecekteki bir zaman girilemez.']]);
        }

        if ($exit->lte($entry)) {
            throw ValidationException::withMessages(['exit_at' => ['Cikis zamani giristen sonra olmali.']]);
        }

        if ($entry->equalTo($currentEntry) && $exit->equalTo($currentExit)) {
            throw ValidationException::withMessages(['entry_at' => ['Giris ve cikis zamani mevcut degerlerle ayni.']]);
        }

        // Ayni plaka veya ayni park yeri, duzeltilen aralikta baska bir islemde olamaz.
        // Karsilastirma diger islemlerin KAYITLI (ham) saatleriyle yapilir.
        $overlap = ParkingSession::withoutGlobalScopes()
            ->where('id', '!=', $session->id)
            ->where('parking_lot_id', $session->parking_lot_id)
            ->where(fn ($query) => $query->where('plate', $session->plate)->orWhere('parking_spot_id', $session->parking_spot_id))
            ->where('entry_at', '<', $exit)
            ->where(fn ($query) => $query->whereNull('exit_at')->orWhere('exit_at', '>', $entry))
            ->exists();

        if ($overlap) {
            throw $this->fail(
                'Duzeltilen saatler ayni plakanin veya ayni park yerinin baska bir islemiyle cakisiyor.',
                'time_overlap',
                409
            );
        }

        try {
            // Kampanya da tarife gibi giriste kopyalanan kosullariyla uygulanir.
            $calc = $this->campaigns->apply(
                $this->calculator->between(TariffTerms::fromArray($session->tariff_terms), $entry, $exit),
                $session->campaign_offers,
            );
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages(['exit_at' => ['Sure gecersiz veya cok uzun.']]);
        }

        $feeAfter = (int) $calc['total_kurus'];

        return [
            'type' => SessionCorrection::TYPE_TIMES,
            'before' => [
                'entry_at' => $currentEntry->toIso8601String(),
                'exit_at' => $currentExit->toIso8601String(),
                'duration_seconds' => $state['duration_seconds'],
                'fee_kurus' => $state['fee_kurus'],
            ],
            'after' => [
                'entry_at' => $entry->toIso8601String(),
                'exit_at' => $exit->toIso8601String(),
                'duration_seconds' => $exit->getTimestamp() - $entry->getTimestamp(),
                'fee_kurus' => $feeAfter,
            ],
            'fee_before' => $state['fee_kurus'],
            'fee_after' => $feeAfter,
            'delta' => $feeAfter - $state['fee_kurus'],
            'moves' => [],
        ];
    }

    private function planFee(array $state, array $data): array
    {
        $feeAfter = (int) $data['fee_kurus'];

        if ($feeAfter > self::MAX_FEE_KURUS) {
            throw ValidationException::withMessages(['fee_kurus' => ['Ucret cok yuksek.']]);
        }

        if ($feeAfter === $state['fee_kurus']) {
            throw ValidationException::withMessages(['fee_kurus' => ['Ucret zaten bu tutar.']]);
        }

        return [
            'type' => SessionCorrection::TYPE_FEE,
            'before' => ['fee_kurus' => $state['fee_kurus']],
            'after' => ['fee_kurus' => $feeAfter],
            'fee_before' => $state['fee_kurus'],
            'fee_after' => $feeAfter,
            'delta' => $feeAfter - $state['fee_kurus'],
            'moves' => [],
        ];
    }

    private function planPaymentMethod(array $state, array $data): array
    {
        if ($state['payment_id'] === null) {
            throw $this->fail('Bu islemde alinmis (odendi) odeme kaydi yok.', 'no_paid_payment', 409);
        }

        $after = $data['payment_method'];

        if ($after === $state['payment_method']) {
            throw ValidationException::withMessages(['payment_method' => ['Odeme yontemi zaten bu.']]);
        }

        $amount = $state['payment_amount_kurus'];

        return [
            'type' => SessionCorrection::TYPE_PAYMENT_METHOD,
            'before' => ['method' => $state['payment_method']],
            'after' => ['method' => $after, 'amount_kurus' => $amount],
            'fee_before' => null,
            'fee_after' => null,
            'delta' => 0,
            // Alinan tutar, eski yontemden yenisine tasinir: net toplam degismez.
            'moves' => [
                ['method' => $state['payment_method'], 'amount' => -$amount],
                ['method' => $after, 'amount' => $amount],
            ],
        ];
    }

    private function previewOf(array $plan): array
    {
        return [
            'type' => $plan['type'],
            'before' => $plan['before'],
            'after' => $plan['after'],
            'fee_before_kurus' => $plan['fee_before'],
            'fee_after_kurus' => $plan['fee_after'],
            'delta_kurus' => $plan['delta'],
            'delta_formatted' => self::signed($plan['delta']),
            'needs_settlement' => $plan['delta'] !== 0,
        ];
    }

    private function minute(string $value): Carbon
    {
        return Carbon::parse($value)->setTimezone('UTC')->startOfMinute();
    }

    private function fail(string $message, string $code, int $status): HttpResponseException
    {
        return new HttpResponseException(response()->json(['message' => $message, 'code' => $code], $status));
    }
}
