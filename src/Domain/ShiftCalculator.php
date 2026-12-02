<?php

namespace Sd\TimeClock\Domain;

use DateTimeImmutable;

/**
 * Derives shifts from punches. Durations are measured between absolute
 * instants, so overnight shifts and timezone representation do not matter.
 */
final class ShiftCalculator
{
    public function __construct(private readonly int $openShiftReviewHours = 16)
    {
    }

    /**
     * @param  list<Punch>  $punches
     * @return list<Shift>
     */
    public function calculate(array $punches, DateTimeImmutable $now): array
    {
        usort($punches, fn (Punch $a, Punch $b) => $a->occurredAt <=> $b->occurredAt);

        $shifts = [];
        $openStart = null;

        foreach ($punches as $punch) {
            if ($punch->type === PunchType::In) {
                if ($openStart !== null) {
                    // An `in` without its `out`: keep it visible for review.
                    $shifts[] = new Shift($openStart, null, null, needsReview: true);
                }
                $openStart = $punch->occurredAt;

                continue;
            }

            if ($openStart === null) {
                continue; // Orphan `out`: nothing to close.
            }

            $shifts[] = new Shift($openStart, $punch->occurredAt, $this->minutesBetween($openStart, $punch->occurredAt));
            $openStart = null;
        }

        if ($openStart !== null) {
            $shifts[] = new Shift($openStart, null, null, $this->isStale($openStart, $now));
        }

        return $shifts;
    }

    private function minutesBetween(DateTimeImmutable $start, DateTimeImmutable $end): int
    {
        return intdiv($end->getTimestamp() - $start->getTimestamp(), 60);
    }

    private function isStale(DateTimeImmutable $start, DateTimeImmutable $now): bool
    {
        return $this->minutesBetween($start, $now) > $this->openShiftReviewHours * 60;
    }
}
