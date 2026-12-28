<?php

namespace App\Services;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\SessionStatus;
use App\Models\AuditLog;
use App\Models\ParkingSession;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Odeme kayitlari. Tutar istemciden ALINMAZ: her zaman islemin kilitli cikis ucretinden gelir.
 * Kilit sirasi: islem -> odeme (cikis akisi park yeri -> islem -> odeme sirasini kullanir; dongu olusmaz).
 */
class PaymentService
{
    public function create(User $user, ParkingSession $session, PaymentMethod $method, PaymentStatus $status): Payment
    {
        try {
            return DB::transaction(function () use ($user, $session, $method, $status) {
                $fresh = ParkingSession::withoutGlobalScopes()->lockForUpdate()->find($session->id);

                $this->assertOpenWithQuote($fresh);

                $amount = (int) $fresh->checkout_fee_kurus;

                if ($amount <= 0) {
                    throw $this->fail('Ucret sifir oldugu icin odeme kaydi gerekmez.', 'no_payment_needed', 409);
                }

                $exists = Payment::withoutGlobalScopes()
                    ->where('parking_session_id', $fresh->id)
                    ->whereIn('status', [PaymentStatus::Pending->value, PaymentStatus::Paid->value])
                    ->exists();

                if ($exists) {
                    throw $this->fail('Bu park islemi icin zaten bir odeme kaydi var.', 'payment_exists', 409);
                }

                $payment = new Payment;
                $payment->forceFill([
                    'business_id' => $fresh->business_id,
                    'parking_lot_id' => $fresh->parking_lot_id,
                    'parking_session_id' => $fresh->id,
                    'amount_kurus' => $amount,
                    'method' => $method,
                    'status' => $status,
                    'created_by_id' => $user->id,
                    'paid_at' => $status === PaymentStatus::Paid ? now() : null,
                    'active_session_id' => $fresh->id,
                ])->save();

                AuditLog::record('payment.created', $payment, [
                    'parking_session_id' => $fresh->id,
                    'amount_kurus' => $amount,
                    'method' => $method->value,
                    'status' => $status->value,
                ], $fresh->business_id, $user);

                return $payment;
            });
        } catch (QueryException $e) {
            if ($e->getCode() !== '23000') {
                throw $e;
            }

            throw $this->fail('Bu park islemi icin zaten bir odeme kaydi var.', 'payment_exists', 409);
        }
    }

    public function markPaid(User $user, Payment $payment): Payment
    {
        return DB::transaction(function () use ($user, $payment) {
            $session = ParkingSession::withoutGlobalScopes()->lockForUpdate()->find($payment->parking_session_id);
            $fresh = Payment::withoutGlobalScopes()->lockForUpdate()->find($payment->id);

            if ($fresh->status === PaymentStatus::Paid) {
                throw $this->fail('Odeme zaten alinmis.', 'already_paid', 409);
            }

            if ($fresh->status === PaymentStatus::Cancelled) {
                throw $this->fail('Iptal edilmis odeme kaydi guncellenemez.', 'payment_cancelled', 409);
            }

            $this->assertOpenWithQuote($session);

            $fresh->forceFill(['status' => PaymentStatus::Paid, 'paid_at' => now()])->save();

            AuditLog::record('payment.paid', $fresh, [
                'parking_session_id' => $fresh->parking_session_id,
                'amount_kurus' => (int) $fresh->amount_kurus,
            ], $fresh->business_id, $user);

            return $fresh;
        });
    }

    /** Yalnizca beklemedeki kayit duzenlenebilir; tutar degistirilemez, yalnizca yontem. */
    public function updatePending(User $user, Payment $payment, PaymentMethod $method): Payment
    {
        return DB::transaction(function () use ($user, $payment, $method) {
            $session = ParkingSession::withoutGlobalScopes()->lockForUpdate()->find($payment->parking_session_id);
            $fresh = Payment::withoutGlobalScopes()->lockForUpdate()->find($payment->id);

            if ($fresh->status !== PaymentStatus::Pending) {
                throw $this->fail(
                    'Odendi veya iptal edilmis kayit degistirilemez. Yanlis kaydi iptal edip yenisini olusturun.',
                    'payment_locked',
                    409
                );
            }

            if ($session->status !== SessionStatus::Active) {
                throw $this->fail('Tamamlanmis islemin odeme kaydi degistirilemez.', 'session_completed', 409);
            }

            $from = $fresh->method->value;
            $fresh->forceFill(['method' => $method])->save();

            AuditLog::record('payment.updated', $fresh, [
                'from_method' => $from,
                'to_method' => $method->value,
            ], $fresh->business_id, $user);

            return $fresh;
        });
    }

    /**
     * Beklemedeki kaydi odeme yetkisi olan personel iptal edebilir. ODENDI kaydi yalnizca isletme
     * yoneticisi iptal eder. Tamamlanmis islemin odemesi iptal edilemez (duzeltme sureci gerekir).
     */
    public function cancel(User $user, Payment $payment, string $reason): Payment
    {
        return DB::transaction(function () use ($user, $payment, $reason) {
            $session = ParkingSession::withoutGlobalScopes()->lockForUpdate()->find($payment->parking_session_id);
            $fresh = Payment::withoutGlobalScopes()->lockForUpdate()->find($payment->id);

            if ($session->status !== SessionStatus::Active) {
                throw $this->fail(
                    'Tamamlanmis islemin odeme kaydi iptal edilemez; yetkili duzeltme surecini kullanin.',
                    'session_completed',
                    409
                );
            }

            if ($fresh->status === PaymentStatus::Cancelled) {
                throw $this->fail('Odeme kaydi zaten iptal edilmis.', 'already_cancelled', 409);
            }

            if ($fresh->status === PaymentStatus::Paid && ! $user->isBusinessAdmin()) {
                throw $this->fail(
                    'Alinmis (odendi) bir odemeyi yalnizca isletme yoneticisi iptal edebilir.',
                    'paid_cancel_requires_admin',
                    403
                );
            }

            $was = $fresh->status;

            $fresh->forceFill([
                'status' => PaymentStatus::Cancelled,
                'cancelled_at' => now(),
                'cancelled_by_id' => $user->id,
                'cancel_reason' => Str::limit($reason, 255, ''),
                'active_session_id' => null,
            ])->save();

            AuditLog::record('payment.cancelled', $fresh, [
                'parking_session_id' => $fresh->parking_session_id,
                'amount_kurus' => (int) $fresh->amount_kurus,
                'was' => $was->value,
                'reason' => Str::limit($reason, 255, ''),
            ], $fresh->business_id, $user);

            return $fresh;
        });
    }

    private function assertOpenWithQuote(?ParkingSession $session): void
    {
        if ($session === null || $session->status !== SessionStatus::Active) {
            throw $this->fail('Bu park islemi zaten tamamlanmis.', 'session_completed', 409);
        }

        if (! $session->checkoutQuoteValid()) {
            throw $this->fail(
                'Once ucreti hesaplayin (checkout); fiyat suresi dolmus olabilir.',
                'checkout_required',
                409
            );
        }
    }

    private function fail(string $message, string $code, int $status): HttpResponseException
    {
        return new HttpResponseException(response()->json(['message' => $message, 'code' => $code], $status));
    }
}
