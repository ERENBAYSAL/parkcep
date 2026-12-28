<?php

namespace Tests\Unit;

use App\Support\Money;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    public function test_formats_kurus_as_turkish_lira(): void
    {
        $this->assertSame('0,00 TL', Money::format(0));
        $this->assertSame('0,05 TL', Money::format(5));
        $this->assertSame('75,00 TL', Money::format(7500));
        $this->assertSame('1.234,50 TL', Money::format(123450));
        $this->assertSame('1.234.567,89 TL', Money::format(123456789));
    }

    public function test_negative_amounts_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Money::format(-1);
    }
}
