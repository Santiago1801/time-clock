<?php

namespace Sd\TimeClock\Tests\Support;

use Carbon\CarbonImmutable;
use Sd\TimeClock\Domain\Clock;

final class FixedClock implements Clock
{
    public function __construct(private CarbonImmutable $now)
    {
    }

    public function now(): CarbonImmutable
    {
        return $this->now;
    }

    public function travelTo(CarbonImmutable $now): void
    {
        $this->now = $now;
    }
}
