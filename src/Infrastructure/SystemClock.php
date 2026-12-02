<?php

namespace Sd\TimeClock\Infrastructure;

use Carbon\CarbonImmutable;
use Sd\TimeClock\Domain\Clock;

final class SystemClock implements Clock
{
    public function now(): CarbonImmutable
    {
        return CarbonImmutable::now('UTC');
    }
}
