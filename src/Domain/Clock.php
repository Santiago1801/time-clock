<?php

namespace Sd\TimeClock\Domain;

use Carbon\CarbonImmutable;

/**
 * Port: the only source of "now". Punch time never comes from client input.
 */
interface Clock
{
    /** Current instant, in UTC. */
    public function now(): CarbonImmutable;
}
