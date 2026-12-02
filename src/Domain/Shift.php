<?php

namespace Sd\TimeClock\Domain;

use DateTimeImmutable;
use DateTimeZone;

/**
 * A worked period derived from an effective `in` punch and its matching
 * `out` punch. `punches` lists the shift's effective punches plus any voided
 * punch that fell inside it, by time.
 */
final class Shift
{
    public readonly bool $needsReview;

    /**
     * @param  list<ReviewReason>  $reviewReasons
     * @param  list<EffectivePunch>  $punches
     */
    public function __construct(
        public readonly DateTimeImmutable $start,
        public readonly ?DateTimeImmutable $end,
        public readonly ?int $durationMinutes,
        public readonly array $reviewReasons = [],
        public readonly array $punches = [],
    ) {
        $this->needsReview = $reviewReasons !== [];
    }

    public function isClosed(): bool
    {
        return $this->end !== null;
    }

    /** True when any of its punches was added, retimed or voided. */
    public function isAdjusted(): bool
    {
        foreach ($this->punches as $punch) {
            if ($punch->isAdjusted()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Every adjustment applied to the shift's punches, oldest first.
     *
     * @return list<AppliedAdjustment>
     */
    public function adjustments(): array
    {
        $adjustments = array_merge(...array_map(fn (EffectivePunch $p) => $p->adjustments, $this->punches));
        usort($adjustments, fn (AppliedAdjustment $a, AppliedAdjustment $b) => [$a->createdAt, $a->id ?? PHP_INT_MAX]
            <=> [$b->createdAt, $b->id ?? PHP_INT_MAX]);

        return $adjustments;
    }

    /** Same shift with every time expressed in the zone. */
    public function inZone(DateTimeZone $zone): self
    {
        return $this->withPunches(array_map(fn (EffectivePunch $p) => $p->inZone($zone), $this->punches), $zone);
    }

    /**
     * @param  array<int, string>  $names  author names keyed by user id
     */
    public function withAuthorNames(array $names): self
    {
        return $this->withPunches(array_map(fn (EffectivePunch $p) => $p->withAuthorNames($names), $this->punches));
    }

    /**
     * @param  list<EffectivePunch>  $punches
     */
    private function withPunches(array $punches, ?DateTimeZone $zone = null): self
    {
        return new self(
            $zone === null ? $this->start : $this->start->setTimezone($zone),
            $zone === null ? $this->end : $this->end?->setTimezone($zone),
            $this->durationMinutes,
            $this->reviewReasons,
            $punches,
        );
    }
}
