<?php

namespace Tests\Unit;

use App\Support\Money;
use PHPUnit\Framework\TestCase;

class MoneySignedTest extends TestCase
{
    public function test_signed_amounts_format_with_a_minus_sign(): void
    {
        $this->assertSame('-30,50 TL', Money::formatSigned(-3050));
        $this->assertSame('0,00 TL', Money::formatSigned(0));
        $this->assertSame('123,45 TL', Money::formatSigned(12345));
        $this->assertSame('-1.234,56 TL', Money::formatSigned(-123456));
    }
}
