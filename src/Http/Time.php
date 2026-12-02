<?php

namespace Sd\TimeClock\Http;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Presents stored UTC instants as ISO 8601 in the configured timezone.
 */
final class Time
{
    public static function iso(?DateTimeInterface $instant): ?string
    {
        if ($instant === null) {
            return null;
        }

        return CarbonImmutable::instance($instant)
            ->setTimezone((string) config('time-clock.timezone', 'UTC'))
            ->toIso8601String();
    }
}
