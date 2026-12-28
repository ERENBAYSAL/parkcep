<?php

namespace App\Support;

/** Türkiye telefon numarası: 0 (veya +90) ve 10 hane; aradaki boşluk, tire ve parantez serbesttir. */
final class Phone
{
    public const RULE = 'regex:/^(\+?90|0)?[\s(]*[2-58]\d{2}[)\s-]*\d{3}[\s-]*\d{2}[\s-]*\d{2}$/';

    public const MESSAGE = 'Telefon numarasını eksiksiz girin (örnek: 0532 000 00 00).';
}
