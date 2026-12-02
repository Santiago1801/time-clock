<?php

namespace Sd\TimeClock\Domain;

use DateTimeImmutable;

/**
 * Derives shifts from punches (plain or effective). Durations are measured
 * between absolute instants, so overnight shifts and timezone representation
 * do not matter.
 *
 * Voided punches never open or close a shift; they are attached to the shift
 * open at their time (or the next one) so the correction stays visible.
 */
final class ShiftCalculator
{
    public function __construct(private readonly int $openShiftReviewHours = 16)
    {
    }

    /**
     * @param  list<Punch|EffectivePunch>  $punches
     * @return list<Shift>
     */
    public function calculate(array $punches, DateTimeImmutable $now): array
    {
        $punches = array_map(
            fn (Punch|EffectivePunch $punch) => $punch instanceof EffectivePunch ? $punch : EffectivePunch::fromPunch($punch),
            $punches,
        );
        usort($punches, fn (EffectivePunch $a, EffectivePunch $b) => $a->effectiveAt <=> $b->effectiveAt);

        $shifts = [];
        $open = null; // the `in` of the open shift
        $current = []; // punches of the open shift
        $pending = []; // voided punches waiting for a shift

        foreach ($punches as $punch) {
            if ($punch->voided) {
                if ($open !== null) {
                    $current[] = $punch;
                } else {
                    $pending[] = $punch;
                }

                continue;
            }

            if ($punch->type === PunchType::In) {
                if ($open !== null) {
                    // An `in` without its `out`: keep it visible for review.
                    $shifts[] = $this->shift($open, null, $current, [ReviewReason::UnmatchedIn]);
                }
                $open = $punch;
                $current = [...$pending, $punch];
                $pending = [];

                continue;
            }

            if ($open === null) {
                continue; // Orphan `out`: nothing to close.
            }

            $shifts[] = $this->shift($open, $punch, [...$current, $punch], []);
            $open = null;
            $current = [];
        }

        if ($open !== null) {
            $reasons = $this->isStale($open->effectiveAt, $now) ? [ReviewReason::OpenTooLong] : [];
            $shifts[] = $this->shift($open, null, $current, $reasons);
        }

        return $shifts;
    }

    /**
     * @param  list<EffectivePunch>  $punches
     * @param  list<ReviewReason>  $reasons
     */
    private function shift(EffectivePunch $in, ?EffectivePunch $out, array $punches, array $reasons): Shift
    {
        foreach ($punches as $punch) {
            if (! $punch->voided && $punch->needsReview) {
                $reasons[] = ReviewReason::FlaggedPunch;
                break;
            }
        }

        return new Shift(
            $in->effectiveAt,
            $out?->effectiveAt,
            $out === null ? null : $this->minutesBetween($in->effectiveAt, $out->effectiveAt),
            $reasons,
            $punches,
        );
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
