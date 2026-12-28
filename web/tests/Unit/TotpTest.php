<?php

namespace Tests\Unit;

use App\Services\Totp;
use PHPUnit\Framework\TestCase;

class TotpTest extends TestCase
{
    /** RFC 6238 test anahtari: ASCII "12345678901234567890" */
    private const RFC_SECRET = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

    public function test_base32_matches_rfc4648_example(): void
    {
        $this->assertSame('MZXW6YTBOI', Totp::base32Encode('foobar'));
        $this->assertSame('foobar', Totp::base32Decode('MZXW6YTBOI'));
        $this->assertSame('12345678901234567890', Totp::base32Decode(self::RFC_SECRET));
    }

    public function test_matches_rfc6238_eight_digit_vectors(): void
    {
        $this->assertSame('94287082', Totp::code(self::RFC_SECRET, 59, 8));
        $this->assertSame('07081804', Totp::code(self::RFC_SECRET, 1111111109, 8));
        $this->assertSame('14050471', Totp::code(self::RFC_SECRET, 1111111111, 8));
        $this->assertSame('89005924', Totp::code(self::RFC_SECRET, 1234567890, 8));
        $this->assertSame('69279037', Totp::code(self::RFC_SECRET, 2000000000, 8));
    }

    public function test_six_digit_codes_are_the_tail_of_the_rfc_vectors(): void
    {
        $this->assertSame('287082', Totp::code(self::RFC_SECRET, 59));
        $this->assertSame('081804', Totp::code(self::RFC_SECRET, 1111111109));
    }

    public function test_verify_accepts_adjacent_window_only(): void
    {
        $code = Totp::code(self::RFC_SECRET, 59); // sayac 1

        $this->assertSame(1, Totp::verify(self::RFC_SECRET, $code, 59));
        $this->assertSame(1, Totp::verify(self::RFC_SECRET, $code, 89));  // sayac 2, +/-1 icinde
        $this->assertNull(Totp::verify(self::RFC_SECRET, $code, 149));    // sayac 4, pencere disinda
    }

    public function test_verify_rejects_replayed_counter(): void
    {
        $code = Totp::code(self::RFC_SECRET, 59);
        $counter = Totp::verify(self::RFC_SECRET, $code, 59);

        $this->assertNotNull($counter);
        $this->assertNull(Totp::verify(self::RFC_SECRET, $code, 59, afterCounter: $counter));
    }

    public function test_verify_rejects_malformed_codes(): void
    {
        $this->assertNull(Totp::verify(self::RFC_SECRET, '12345', 59));
        $this->assertNull(Totp::verify(self::RFC_SECRET, '1234567', 59));
        $this->assertNull(Totp::verify(self::RFC_SECRET, 'abcdef', 59));
        $this->assertNull(Totp::verify(self::RFC_SECRET, '', 59));
    }

    public function test_generated_secret_is_valid_base32(): void
    {
        $secret = Totp::generateSecret();

        $this->assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', $secret);
        $this->assertSame(20, strlen(Totp::base32Decode($secret)));
    }
}
