<?php

namespace App\Services;

use InvalidArgumentException;

/**
 * RFC 6238 TOTP (HMAC-SHA1, 6 hane, 30 sn) ve RFC 4648 Base32.
 * Authenticator uygulamalariyla (Google/Microsoft Authenticator, Authy vb.) uyumludur.
 */
class Totp
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public const PERIOD = 30;

    public static function generateSecret(int $bytes = 20): string
    {
        return self::base32Encode(random_bytes($bytes));
    }

    public static function base32Encode(string $data): string
    {
        $bits = '';
        foreach (str_split($data) as $char) {
            $bits .= str_pad(decbin(ord($char)), 8, '0', STR_PAD_LEFT);
        }

        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            $out .= self::ALPHABET[bindec(str_pad($chunk, 5, '0', STR_PAD_RIGHT))];
        }

        return $out;
    }

    public static function base32Decode(string $encoded): string
    {
        $encoded = strtoupper(rtrim(str_replace(' ', '', $encoded), '='));

        $bits = '';
        foreach (str_split($encoded) as $char) {
            $position = strpos(self::ALPHABET, $char);

            if ($position === false) {
                throw new InvalidArgumentException('Gecersiz Base32 karakteri.');
            }

            $bits .= str_pad(decbin($position), 5, '0', STR_PAD_LEFT);
        }

        $out = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) < 8) {
                break;
            }

            $out .= chr(bindec($byte));
        }

        return $out;
    }

    public static function codeForCounter(string $secret, int $counter, int $digits = 6): string
    {
        $hash = hash_hmac('sha1', pack('J', $counter), self::base32Decode($secret), true);
        $offset = ord($hash[19]) & 0x0F;

        $value = ((ord($hash[$offset]) & 0x7F) << 24)
            | ((ord($hash[$offset + 1]) & 0xFF) << 16)
            | ((ord($hash[$offset + 2]) & 0xFF) << 8)
            | (ord($hash[$offset + 3]) & 0xFF);

        return str_pad((string) ($value % (10 ** $digits)), $digits, '0', STR_PAD_LEFT);
    }

    public static function code(string $secret, int $timestamp, int $digits = 6): string
    {
        return self::codeForCounter($secret, intdiv($timestamp, self::PERIOD), $digits);
    }

    /**
     * Kod gecerliyse eslesen zaman sayacini, degilse null doner.
     * $afterCounter verilirse o sayac ve oncesi kabul edilmez (ayni kodun tekrar kullanimini onler).
     * $window: saat farki toleransi, +/- kac 30 saniyelik dilim.
     */
    public static function verify(
        string $secret,
        string $code,
        int $timestamp,
        ?int $afterCounter = null,
        int $window = 1,
    ): ?int {
        $code = str_replace(' ', '', $code);

        if (! preg_match('/^\d{6}$/', $code)) {
            return null;
        }

        $current = intdiv($timestamp, self::PERIOD);
        $matched = null;

        for ($i = -$window; $i <= $window; $i++) {
            $counter = $current + $i;

            if ($counter < 0) {
                continue;
            }

            if ($afterCounter !== null && $counter <= $afterCounter) {
                continue;
            }

            if (hash_equals(self::codeForCounter($secret, $counter), $code)) {
                $matched = $counter;
            }
        }

        return $matched;
    }

    public static function uri(string $secret, string $account, string $issuer): string
    {
        return 'otpauth://totp/'.rawurlencode($issuer.':'.$account)
            .'?secret='.$secret
            .'&issuer='.rawurlencode($issuer)
            .'&algorithm=SHA1&digits=6&period='.self::PERIOD;
    }
}
