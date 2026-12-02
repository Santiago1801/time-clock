<?php

namespace Sd\TimeClock\Domain;

use DateTimeImmutable;

/**
 * A worked period derived from an `in` punch and its matching `out` punch.
 */
final class Shift
{
    public function __construct(
        public readonly DateTimeImmutable $start,
        public readonly ?DateTimeImmutable $end,
        public readonly ?int $durationMinutes,
        public readonly bool $needsReview = false,
    ) {
    }

    public function isClosed(): bool
    {
        return $this->end !== null;
    }
}
