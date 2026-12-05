<?php

namespace Tests\Unit;

use App\Support\Totp;
use PHPUnit\Framework\TestCase;

class TotpTest extends TestCase
{
    private const RFC_SECRET = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

    public function test_totp_matches_rfc_6238_sha1_test_vector(): void
    {
        $this->assertSame('287082', Totp::codeAt(self::RFC_SECRET, 59));
        $this->assertSame(1, Totp::verify(self::RFC_SECRET, '287082', 59));
    }

    public function test_totp_verification_rejects_replayed_time_step(): void
    {
        $this->assertNull(Totp::verify(self::RFC_SECRET, '287082', 59, 1));
    }

    public function test_totp_verification_rejects_malformed_codes(): void
    {
        $this->assertNull(Totp::verify(self::RFC_SECRET, '12AB56', 59));
        $this->assertNull(Totp::verify(self::RFC_SECRET, '12345', 59));
    }

    public function test_recovery_codes_are_unique_and_formatted(): void
    {
        $codes = Totp::generateRecoveryCodes();

        $this->assertCount(10, $codes);
        $this->assertCount(10, array_unique($codes));
        foreach ($codes as $code) {
            $this->assertMatchesRegularExpression('/^[A-F0-9]{5}-[A-F0-9]{5}$/', $code);
        }
    }
}
