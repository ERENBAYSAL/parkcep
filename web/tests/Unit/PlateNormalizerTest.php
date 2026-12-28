<?php

namespace Tests\Unit;

use App\Services\PlateNormalizer;
use PHPUnit\Framework\TestCase;

class PlateNormalizerTest extends TestCase
{
    public function test_different_spellings_normalize_to_the_same_plate(): void
    {
        foreach ([' 34 abc 123 ', '34-ABC-123', '34abc123', "34\tAbC  123", '34 ABC-123'] as $input) {
            $this->assertSame('34ABC123', PlateNormalizer::normalize($input), $input);
        }

        $this->assertSame('', PlateNormalizer::normalize(null));
        $this->assertSame('', PlateNormalizer::normalize(['34ABC123']));
        $this->assertSame('', PlateNormalizer::normalize(''));
    }

    public function test_valid_plates(): void
    {
        foreach (['34ABC123', '34ABC12', '06A1234', '06AB123', '06AB1234', '81Z1234', '34A12345', '01AB123', '35DE4567'] as $plate) {
            $this->assertTrue(PlateNormalizer::isValid($plate), $plate);
        }
    }

    public function test_invalid_plates(): void
    {
        $invalid = [
            '',
            '00ABC123',   // il kodu 00
            '82ABC123',   // il kodu 82
            '34QBC123',   // Q yok
            '34WBC123',   // W yok
            '34XBC123',   // X yok
            '34ABC1',     // cok az rakam
            '34ABCD12',   // 4 harf
            '34A123',     // 1 harfte 3 rakam
            '3ABC123',    // il kodu tek hane
            '34ABC1234',  // 3 harfte 4 rakam
            '34A123456',  // 1 harfte 6 rakam
            '34AB12',     // 2 harfte 2 rakam
            '34AB12345',  // 2 harfte 5 rakam
            '34ABC123!',  // gecersiz karakter
            '34ÇBC123',   // Turkce ozel harf
        ];

        foreach ($invalid as $plate) {
            $this->assertFalse(PlateNormalizer::isValid($plate), $plate);
        }
    }

    public function test_format(): void
    {
        $this->assertSame('34 ABC 123', PlateNormalizer::format('34ABC123'));
        $this->assertSame('06 A 1234', PlateNormalizer::format('06A1234'));
        $this->assertSame('34 A 12345', PlateNormalizer::format('34A12345'));
        $this->assertSame('GECERSIZ', PlateNormalizer::format('GECERSIZ'));
    }
}
