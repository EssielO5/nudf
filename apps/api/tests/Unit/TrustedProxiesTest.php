<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Http\TrustedProxies;
use PHPUnit\Framework\TestCase;

class TrustedProxiesTest extends TestCase
{
    public function test_empty_value_trusts_no_proxy(): void
    {
        $this->assertSame([], TrustedProxies::fromString(null));
        $this->assertSame([], TrustedProxies::fromString(''));
        $this->assertSame([], TrustedProxies::fromString(' , '));
    }

    public function test_valid_ips_and_cidrs_are_kept(): void
    {
        $this->assertSame(
            ['127.0.0.1', '10.0.0.0/8', '2001:db8::/32'],
            TrustedProxies::fromString(' 127.0.0.1, 10.0.0.0/8 ,2001:db8::/32 '),
        );
    }

    public function test_invalid_entries_are_ignored(): void
    {
        $this->assertSame(
            ['192.168.1.1'],
            TrustedProxies::fromString('192.168.1.1, invalid, 999.0.0.0/8, 10.0.0.0/33, 2001:db8::/129'),
        );
    }
}
