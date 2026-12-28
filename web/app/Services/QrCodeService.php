<?php

namespace App\Services;

use App\Enums\ReservationStatus;
use App\Models\ParkingLot;
use App\Models\Reservation;

/**
 * Rezervasyon QR kodlari. Kod 192 bit rastgele bir degerdir; rezervasyon numarasi icermez.
 * Veritabaninda sifreli (musteri tekrar gorebilsin diye) ve SHA-256 ozetiyle (arama icin) saklanir.
 *
 * Gecerlilik penceresi: baslangictan EARLY_ENTRY_MINUTES once ... baslangic + tolerans suresi.
 */
class QrCodeService
{
    public const PREFIX = 'PKY1.';

    public const EARLY_ENTRY_MINUTES = 15;

    public static function newToken(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '=');
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /** Mevcut rezervasyona kod atar (onay akisi bunu kendi icinde yapar; testler ve onarim icin). */
    public function issue(Reservation $reservation): Reservation
    {
        $token = self::newToken();

        $reservation->forceFill([
            'qr_token' => $token,
            'qr_token_hash' => self::hashToken($token),
        ])->save();

        return $reservation;
    }

    /** Oturumdaki kullanicinin isletmesiyle sinirlidir (TenantScope): baska isletmenin kodu bulunamaz. */
    public function find(string $code): ?Reservation
    {
        if (! str_starts_with($code, self::PREFIX)) {
            return null;
        }

        $token = substr($code, strlen(self::PREFIX));

        if ($token === '' || strlen($token) > 64 || ! preg_match('/^[A-Za-z0-9_-]+$/', $token)) {
            return null;
        }

        return Reservation::where('qr_token_hash', self::hashToken($token))->first();
    }

    /**
     * @return array{valid: bool, reason: ?string, message: string, reservation: ?Reservation, expose: bool, valid_from?: string}
     */
    public function verify(ParkingLot $lot, string $code, ?string $plate): array
    {
        return $this->verifyReservation($lot, $this->find(trim($code)), $plate);
    }

    /** Kodu okutulan veya (QR gosterilemiyorsa) personelin sectigi rezervasyon ayni kurallarla dogrulanir. */
    public function verifyReservation(ParkingLot $lot, ?Reservation $reservation, ?string $plate): array
    {
        if ($reservation === null) {
            return $this->result(false, 'invalid_code', 'QR kod gecersiz veya taninmiyor.');
        }

        $reservation->loadMissing(['parkingLot', 'parkingSpot', 'user']);

        if ((int) $reservation->parking_lot_id !== (int) $lot->id) {
            return $this->result(false, 'wrong_lot', 'Bu rezervasyon baska bir otoparka ait.', $reservation, false);
        }

        $status = $reservation->status;

        if ($status === ReservationStatus::Cancelled) {
            return $this->result(false, 'cancelled', 'Rezervasyon iptal edilmis.', $reservation);
        }

        if (in_array($status, [ReservationStatus::InProgress, ReservationStatus::Completed], true)
            || $reservation->qr_used_at !== null) {
            return $this->result(false, 'used', 'QR kod daha once kullanilmis.', $reservation);
        }

        if ($status === ReservationStatus::NoShow) {
            return $this->result(false, 'expired', 'Gec kalma toleransi dolmus; rezervasyon gecersiz.', $reservation);
        }

        if ($status !== ReservationStatus::Confirmed) {
            return $this->result(false, 'invalid_code', 'QR kod gecersiz veya taninmiyor.');
        }

        $from = $reservation->qrValidFrom();
        $until = $reservation->qrValidUntil();

        if (now()->lt($from)) {
            return $this->result(
                false,
                'too_early',
                'Giris icin henuz erken. Rezervasyon saatinden en fazla '.self::EARLY_ENTRY_MINUTES.' dakika once girilebilir.',
                $reservation,
                true,
                ['valid_from' => $from->toIso8601String()],
            );
        }

        if ($until === null || now()->gt($until)) {
            return $this->result(false, 'expired', 'Rezervasyonun giris suresi dolmus.', $reservation);
        }

        if ($plate !== null && $plate !== $reservation->plate) {
            return $this->result(
                false,
                'plate_mismatch',
                'Plaka rezervasyondaki plakayla uyusmuyor. Giris yapilmamali.',
                $reservation,
            );
        }

        return $this->result(true, null, 'QR kod gecerli.', $reservation);
    }

    private function result(
        bool $valid,
        ?string $reason,
        string $message,
        ?Reservation $reservation = null,
        bool $expose = true,
        array $extra = [],
    ): array {
        return [
            'valid' => $valid,
            'reason' => $reason,
            'message' => $message,
            'reservation' => $reservation,
            'expose' => $expose,
        ] + $extra;
    }
}
