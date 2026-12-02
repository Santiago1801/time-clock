<?php

namespace Sd\TimeClock\Application;

use DateTimeImmutable;
use Sd\TimeClock\Domain\Adjustment;
use Sd\TimeClock\Domain\AdjustmentAction;
use Sd\TimeClock\Domain\Clock;
use Sd\TimeClock\Domain\EffectiveTimeline;
use Sd\TimeClock\Domain\EmployeeLock;
use Sd\TimeClock\Domain\Exceptions\AdjustmentRejected;
use Sd\TimeClock\Domain\PunchAdjustmentRepository;
use Sd\TimeClock\Domain\PunchEventRepository;

/**
 * Use case: an admin corrects an employee's punches. Originals are never
 * touched; each correction is stored as an audited adjustment.
 *
 * Rules: a reason of at least `reasonMinLength` characters; no self
 * adjustment unless allowed; times neither in the future nor older than
 * `maxAgeDays` (also for the punch being voided or retimed); and the
 * corrected timeline must not break the shift rules in a way the current
 * one does not already. Several corrections are validated and stored
 * together, all or nothing, while holding the employee lock.
 */
final class CorrectPunches
{
    public function __construct(
        private readonly PunchEventRepository $punches,
        private readonly PunchAdjustmentRepository $adjustments,
        private readonly EmployeeLock $lock,
        private readonly Clock $clock,
        private readonly int $maxAgeDays = 62,
        private readonly int $reasonMinLength = 5,
        private readonly bool $allowSelfAdjustment = false,
    ) {
    }

    /**
     * @param  list<Correction>  $corrections
     * @return list<Adjustment> the stored adjustments, in request order
     *
     * @throws AdjustmentRejected
     */
    public function handle(int $employeeId, int $authorId, string $reason, array $corrections): array
    {
        $reason = trim($reason);
        $minLength = max(1, $this->reasonMinLength);
        if (mb_strlen($reason) < $minLength) {
            throw new AdjustmentRejected(AdjustmentRejected::REASON_TOO_SHORT, ['min' => $minLength]);
        }

        if ($employeeId === $authorId && ! $this->allowSelfAdjustment) {
            throw new AdjustmentRejected(AdjustmentRejected::SELF_ADJUSTMENT);
        }

        if ($corrections === []) {
            throw new AdjustmentRejected(AdjustmentRejected::INCOMPLETE);
        }

        $now = $this->clock->now();
        $oldest = $now->subDays($this->maxAgeDays);

        foreach ($corrections as $correction) {
            $this->assertTimeAllowed($correction->occurredAt, $now, $oldest);
        }

        return $this->lock->forEmployee($employeeId, function () use ($employeeId, $authorId, $reason, $corrections, $now, $oldest) {
            $timeline = EffectiveTimeline::of(
                $this->punches->allForUser($employeeId),
                $this->adjustments->forUsers([$employeeId]),
            );
            $before = $timeline->violations();

            $pending = [];
            foreach ($corrections as $correction) {
                $this->assertTargetNotTooOld($timeline, $correction, $oldest);

                $adjustment = $correction->toAdjustment($employeeId, $reason, $authorId, $now);
                $timeline = $timeline->apply($adjustment);
                $pending[] = $adjustment;
            }

            if (array_diff($timeline->violations(), $before) !== []) {
                throw new AdjustmentRejected(AdjustmentRejected::INVALID_TIMELINE);
            }

            return array_map(fn (Adjustment $adjustment) => $this->adjustments->append($adjustment), $pending);
        });
    }

    private function assertTimeAllowed(?DateTimeImmutable $time, DateTimeImmutable $now, DateTimeImmutable $oldest): void
    {
        if ($time === null) {
            return;
        }

        if ($time > $now) {
            throw new AdjustmentRejected(AdjustmentRejected::FUTURE_TIME);
        }

        if ($time < $oldest) {
            throw new AdjustmentRejected(AdjustmentRejected::TOO_OLD, ['days' => $this->maxAgeDays]);
        }
    }

    private function assertTargetNotTooOld(EffectiveTimeline $timeline, Correction $correction, DateTimeImmutable $oldest): void
    {
        if (! in_array($correction->action, [AdjustmentAction::Void, AdjustmentAction::Retime], true)) {
            return;
        }

        $target = match (true) {
            $correction->punchEventId !== null => $timeline->original($correction->punchEventId),
            $correction->adjustmentId !== null => $timeline->added($correction->adjustmentId),
            default => null,
        };

        if ($target !== null && $target->effectiveAt < $oldest) {
            throw new AdjustmentRejected(AdjustmentRejected::TOO_OLD, ['days' => $this->maxAgeDays]);
        }
    }
}
