<?php

declare(strict_types=1);

use GamesList\Data\RateLimiter;

final class RateLimiterTest extends TestCase
{
    public function testAClientGetsTheLimitThenIsRefused(): void
    {
        $limiter = new RateLimiter($this->listDatabase(), $this->tables(), 600, 3);
        $now = 1_800_000_100;
        foreach ([1, 2, 3] as $n) {
            $this->assertSame(true, $limiter->allow('203.0.113.1', $now), "use {$n} is allowed");
        }
        $this->assertSame(false, $limiter->allow('203.0.113.1', $now), 'the fourth is refused');
        $this->assertSame(false, $limiter->allow('203.0.113.1', $now + 10), 'and so is the next, in the same window');
        $this->assertSame(true, $limiter->allow('203.0.113.2', $now), 'another client is not affected');
    }

    public function testTheCountStartsAgainInTheNextWindow(): void
    {
        $limiter = new RateLimiter($this->listDatabase(), $this->tables(), 600, 1);
        $start = 1_800_000_000 - 1_800_000_000 % 600;
        $this->assertSame(true, $limiter->allow('203.0.113.1', $start + 5), 'first');
        $this->assertSame(false, $limiter->allow('203.0.113.1', $start + 599), 'refused at the end of the window');
        $this->assertSame(true, $limiter->allow('203.0.113.1', $start + 600), 'allowed in the next one');
    }

    public function testAnIpv6ClientCountsByItsSixtyFourBitPrefix(): void
    {
        $limiter = new RateLimiter($this->listDatabase(), $this->tables(), 600, 1);
        $this->assertSame(true, $limiter->allow('2001:db8:1:2::1', 1_800_000_000), 'first');
        $this->assertSame(false, $limiter->allow('2001:db8:1:2:ffff:ffff:ffff:ffff', 1_800_000_000), 'another address in the same /64');
        $this->assertSame(true, $limiter->allow('2001:db8:1:3::1', 1_800_000_000), 'another /64');
        $this->assertSame(64, strlen(RateLimiter::client('203.0.113.1')), 'a hash, not the address');
        $this->assertTrue(!str_contains(RateLimiter::client('203.0.113.1'), '203'), 'the address is not stored');
    }

    public function testOldWindowsArePurged(): void
    {
        $pdo = $this->listDatabase();
        $limiter = new RateLimiter($pdo, $this->tables(), 600, 5);
        $limiter->allow('203.0.113.1', 1_800_000_000);
        $limiter->allow('203.0.113.1', 1_800_100_000);
        $limiter->purge(1_800_100_000);
        $count = $pdo->query('SELECT COUNT(*) FROM ' . $this->tables()->rateLimits());
        $this->assertSame('1', $count === false ? '' : (string) $count->fetchColumn(), 'only the current window is kept');
    }
}
