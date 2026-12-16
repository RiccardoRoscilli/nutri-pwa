<?php

namespace Tests\Unit;

use App\Domain\FollowUp\WeightTrend;
use App\Support\Totp;
use PHPUnit\Framework\TestCase;

class WeightTrendTest extends TestCase
{
    public function test_delta_uses_decimal_arithmetic(): void
    {
        $this->assertSame(['delta_kg' => '-0.80', 'delta_pct' => '-1.00'], WeightTrend::between('80.00', '79.20'));
        $this->assertSame(['delta_kg' => '0.10', 'delta_pct' => '0.13'], WeightTrend::between('79.0', '79.1'));
        $this->assertNull(WeightTrend::between(null, '79'));
    }

    public function test_totp_rfc6238_vector(): void
    {
        // Vettore RFC 6238 (SHA1, T=59) → 94287082, ultime 6 cifre 287082
        $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ'; // "12345678901234567890"
        $this->assertSame('287082', Totp::code($secret, 59));
    }
}
