<?php

namespace App\Services;

/**
 * Turkiye plakasi icin tek normalizasyon ve dogrulama noktasi.
 * Arac kaydi, rezervasyon, QR dogrulama ve giris-cikis ayni sinifi kullanir.
 *
 * Kapsam: standart sivil plakalar. Ozel plakalar (diplomatik, gecici vb.) kabul edilmez.
 */
class PlateNormalizer
{
    /** Il kodu 01-81, ardindan 1 harf+4-5 rakam, 2 harf+3-4 rakam veya 3 harf+2-3 rakam. Q, W, X yok. */
    public const PATTERN = '/^(0[1-9]|[1-7][0-9]|8[01])([ABCDEFGHIJKLMNOPRSTUVYZ]\d{4,5}|[ABCDEFGHIJKLMNOPRSTUVYZ]{2}\d{3,4}|[ABCDEFGHIJKLMNOPRSTUVYZ]{3}\d{2,3})$/';

    /** Buyuk harfe cevirir, bosluk ve tireleri kaldirir. Gecersiz karakterleri silmez; dogrulama onlari yakalar. */
    public static function normalize(mixed $plate): string
    {
        if (! is_string($plate)) {
            return '';
        }

        $plate = mb_strtoupper(trim($plate), 'UTF-8');

        return preg_replace('/[\s\-]+/u', '', $plate) ?? '';
    }

    public static function isValid(string $normalized): bool
    {
        return preg_match(self::PATTERN, $normalized) === 1;
    }

    /** "34ABC123" -> "34 ABC 123". Gecersiz girdi oldugu gibi doner. */
    public static function format(string $normalized): string
    {
        if (! self::isValid($normalized)) {
            return $normalized;
        }

        preg_match('/^(\d{2})([A-Z]+)(\d+)$/', $normalized, $m);

        return $m[1].' '.$m[2].' '.$m[3];
    }
}
