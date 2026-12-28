<?php

namespace App\Support;

use InvalidArgumentException;

/** Para birimi TL; tutarlar her yerde tam sayi kurustur (kayan noktali sayi kullanilmaz). */
final class Money
{
    public const CURRENCY = 'TRY';

    /** 123456 -> "1.234,56 TL" */
    public static function format(int $kurus): string
    {
        if ($kurus < 0) {
            throw new InvalidArgumentException('Tutar negatif olamaz.');
        }

        return number_format(intdiv($kurus, 100), 0, ',', '.')
            .','.str_pad((string) ($kurus % 100), 2, '0', STR_PAD_LEFT).' TL';
    }

    /** Duzeltme satirlari gibi eksi olabilen tutarlar icin: -3050 -> "-30,50 TL". */
    public static function formatSigned(int $kurus): string
    {
        return ($kurus < 0 ? '-' : '').self::format(abs($kurus));
    }
}
