<?php

namespace Sd\TimeClock\Application;

use InvalidArgumentException;
use Sd\TimeClock\Domain\Adjustment;
use Sd\TimeClock\Domain\AdjustmentAction;
use Sd\TimeClock\Domain\Clock;
use Sd\TimeClock\Domain\Credential;
use Sd\TimeClock\Domain\CredentialRepository;
use Sd\TimeClock\Domain\EffectiveTimeline;
use Sd\TimeClock\Domain\EmployeeDirectory;
use Sd\TimeClock\Domain\Punch;
use Sd\TimeClock\Domain\PunchAdjustmentRepository;
use Sd\TimeClock\Domain\PunchEventRepository;
use Sd\TimeClock\Domain\PunchType;
use Sd\TimeClock\Domain\ReportPeriod;
use Sd\TimeClock\Domain\Shift;
use Sd\TimeClock\Domain\ShiftCalculator;

/**
 * Query: shifts per employee for whole local days, computed from the
 * effective timeline (original punches + audited adjustments).
 *
 * A shift belongs to the period when it STARTS inside it (effective time);
 * an overnight shift is reported whole, with the `out` that falls after the
 * period. Open shifts are flagged against the server Clock.
 */
final class ShiftReport
{
    public function __construct(
        private readonly PunchEventRepository $punches,
        private readonly ShiftCalculator $calculator,
        private readonly Clock $clock,
        private readonly EmployeeDirectory $employees,
        private readonly CredentialRepository $credentials,
        private readonly PunchAdjustmentRepository $adjustments,
        private readonly string $timezone,
    ) {
    }

    /**
     * @param  string  $startDate  Y-m-d in the report timezone (inclusive)
     * @param  string  $endDate  Y-m-d in the report timezone (inclusive)
     * @return list<EmployeeReport> ordered by name
     *
     * @throws InvalidArgumentException on malformed dates or end before start
     */
    public function forDates(string $startDate, string $endDate, ?int $userId = null): array
    {
        return $this->forPeriod(ReportPeriod::fromLocalDates($startDate, $endDate, $this->timezone), $userId);
    }

    /**
     * @return list<EmployeeReport> ordered by name
     */
    public function forPeriod(ReportPeriod $period, ?int $userId = null): array
    {
        $now = $this->clock->now();
        $reports = [];

        foreach ($this->timelinesByUser($period, $userId) as $id => $timeline) {
            $shifts = array_values(array_filter(
                $this->calculator->calculate($timeline->all(), $now),
                fn (Shift $shift) => $period->contains($shift->start),
            ));

            if ($shifts !== []) {
                $reports[$id] = array_map(fn (Shift $shift) => $shift->inZone($period->timezone), $shifts);
            }
        }

        return $this->present($reports);
    }

    /**
     * Each employee's effective timeline around the period: originals in the
     * period, originals retimed into it, adds from the period start on, and
     * (for a shift still open at the end) the next original punch, which
     * closes it or proves it abandoned, wherever it falls.
     *
     * @return array<int, EffectiveTimeline>
     */
    private function timelinesByUser(ReportPeriod $period, ?int $userId): array
    {
        $originals = [];
        foreach ($this->punches->between($period->from, $period->until, $userId) as $punch) {
            $originals[(int) $punch->userId][(int) $punch->id] = $punch;
        }

        $userIds = array_values(array_unique([
            ...array_keys($originals),
            ...$this->adjustments->userIdsWithTimesBetween($period->from, $period->until, $userId),
        ]));

        $adjustments = [];
        foreach ($this->adjustments->forUsers($userIds) as $adjustment) {
            $adjustments[$adjustment->userId][] = $adjustment;
        }

        $this->loadRetimedIntoPeriod($originals, $adjustments, $period);

        $timelines = [];
        foreach ($userIds as $id) {
            $relevant = array_values(array_filter(
                $adjustments[$id] ?? [],
                fn (Adjustment $a) => $a->action !== AdjustmentAction::Add || $a->occurredAt >= $period->from,
            ));
            $timeline = EffectiveTimeline::of(array_values($originals[$id] ?? []), $relevant);

            if ($this->isOpenAtEnd($timeline, $period)) {
                $next = $this->punches->firstForUserFrom($id, $period->until);
                if ($next !== null && ! isset($originals[$id][(int) $next->id])) {
                    $originals[$id][(int) $next->id] = $next;
                    $timeline = EffectiveTimeline::of(array_values($originals[$id]), $relevant);
                }
            }

            $timelines[$id] = $timeline;
        }

        return $timelines;
    }

    /**
     * @param  array<int, array<int, Punch>>  $originals
     * @param  array<int, list<Adjustment>>  $adjustments
     */
    private function loadRetimedIntoPeriod(array &$originals, array $adjustments, ReportPeriod $period): void
    {
        $missing = [];
        foreach ($adjustments as $id => $list) {
            foreach ($list as $adjustment) {
                if ($adjustment->action === AdjustmentAction::Retime
                    && $adjustment->punchEventId !== null
                    && $period->contains($adjustment->occurredAt)
                    && ! isset($originals[$id][$adjustment->punchEventId])) {
                    $missing[] = $adjustment->punchEventId;
                }
            }
        }

        foreach ($this->punches->findMany($missing) as $punch) {
            $originals[(int) $punch->userId][(int) $punch->id] = $punch;
        }
    }

    private function isOpenAtEnd(EffectiveTimeline $timeline, ReportPeriod $period): bool
    {
        $last = null;
        foreach ($timeline->punches() as $punch) {
            if ($punch->effectiveAt < $period->until) {
                $last = $punch;
            } else {
                return false; // something after the period already closes it
            }
        }

        return $last?->type === PunchType::In;
    }

    /**
     * @param  array<int, list<Shift>>  $shiftsByUser
     * @return list<EmployeeReport>
     */
    private function present(array $shiftsByUser): array
    {
        if ($shiftsByUser === []) {
            return [];
        }

        $authorIds = [];
        foreach ($shiftsByUser as $shifts) {
            foreach ($shifts as $shift) {
                foreach ($shift->adjustments() as $adjustment) {
                    $authorIds[] = $adjustment->authorId;
                }
            }
        }

        $employees = $this->employees->findMany(array_values(array_unique([...array_keys($shiftsByUser), ...$authorIds])));
        $names = array_map(fn ($employee) => $employee->name, $employees);
        $codes = [];
        foreach ($this->credentials->all() as $credential) {
            /** @var Credential $credential */
            $codes[$credential->userId] = $credential->employeeCode;
        }

        $reports = [];
        foreach ($shiftsByUser as $id => $shifts) {
            $reports[] = new EmployeeReport(
                userId: $id,
                name: $employees[$id]->name ?? null,
                employeeCode: $codes[$id] ?? null,
                shifts: array_map(fn (Shift $shift) => $shift->withAuthorNames($names), $shifts),
                totalMinutes: array_sum(array_map(fn (Shift $shift) => $shift->durationMinutes ?? 0, $shifts)),
            );
        }

        usort($reports, fn (EmployeeReport $a, EmployeeReport $b) => [mb_strtolower((string) $a->name), $a->userId]
            <=> [mb_strtolower((string) $b->name), $b->userId]);

        return $reports;
    }
}
