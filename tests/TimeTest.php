<?php

declare(strict_types=1);

use GamesList\Time;

final class TimeTest extends TestCase
{
    public function testItReadsUtcTimesWithAZ(): void
    {
        $this->assertSame(1_798_477_740, Time::parse('2026-12-28T17:09:00Z'), 'a time');
        $this->assertSame(Time::parse('2027-01-28T17:09:00Z'), Time::parse('2027-01-28T17:09:00.250Z'), 'a fraction is dropped');
        $this->assertSame('2027-01-28T17:09:00Z', Time::iso((int) Time::parse('2027-01-28T17:09:00.9Z')), 'written back');
        $this->assertSame('2027-01-28 17:09 UTC', Time::display((int) Time::parse('2027-01-28T17:09:00Z')), 'shown');
    }

    public function testItRefusesEverythingElse(): void
    {
        foreach (['', '2027-01-28', '2027-01-28T17:09:00', '2027-01-28T17:09:00+00:00', '2027-01-28 17:09:00Z', '2027-01-28t17:09:00z',
            '2027-02-30T00:00:00Z', '2027-13-01T00:00:00Z', '2027-01-01T24:00:00Z', '2027-01-01T00:60:00Z', '2027-01-01T00:00:60Z',
            '1969-12-31T23:59:59Z', ' 2027-01-28T17:09:00Z', "2027-01-28T17:09:00Z\n"] as $bad) {
            $this->assertSame(null, Time::parse($bad), var_export($bad, true));
        }
    }
}
