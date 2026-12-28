<?php

namespace App\Support;

/** Tarayıcı kimliğinden okunabilir cihaz etiketi üretir: "Chrome · macOS". */
final class UserAgent
{
    public static function describe(string $agent): string
    {
        $os = match (true) {
            (bool) preg_match('/iPhone|iPad|iPod/i', $agent) => 'iOS',
            (bool) preg_match('/Android/i', $agent) => 'Android',
            (bool) preg_match('/Windows/i', $agent) => 'Windows',
            (bool) preg_match('/Macintosh|Mac OS X/i', $agent) => 'macOS',
            (bool) preg_match('/Linux/i', $agent) => 'Linux',
            default => 'Bilinmeyen cihaz',
        };

        $browser = match (true) {
            (bool) preg_match('/Edg\//i', $agent) => 'Edge',
            (bool) preg_match('/OPR\/|Opera/i', $agent) => 'Opera',
            (bool) preg_match('/Firefox|FxiOS/i', $agent) => 'Firefox',
            (bool) preg_match('/Chrome|CriOS/i', $agent) => 'Chrome',
            (bool) preg_match('/Safari/i', $agent) => 'Safari',
            default => 'Tarayıcı',
        };

        return "{$browser} · {$os}";
    }
}
