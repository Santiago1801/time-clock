<?php

namespace Sd\TimeClock\Application;

use DateTimeImmutable;
use Sd\TimeClock\Domain\Adjustment;
use Sd\TimeClock\Domain\EmployeeDirectory;
use Sd\TimeClock\Domain\Punch;
use Sd\TimeClock\Domain\PunchAdjustmentRepository;
use Sd\TimeClock\Domain\PunchEventRepository;
use Sd\TimeClock\Domain\PunchType;
use Sd\TimeClock\Domain\ReportPeriod;

/**
 * Query: the corrections log (who, when, what, why), newest first. The
 * period filters on when the correction was MADE.
 */
final class AdjustmentAudit
{
    public function __construct(
        private readonly PunchAdjustmentRepository $adjustments,
        private readonly PunchEventRepository $punches,
        private readonly EmployeeDirectory $employees,
    ) {
    }

    /**
     * `target` is the corrected punch as recorded (original event, or the
     * `add` being voided); null for an `add`.
     *
     * @return list<array{adjustment: Adjustment, employee: ?string, author: ?string, target: ?array{type: PunchType, occurred_at: DateTimeImmutable}}>
     */
    public function forPeriod(ReportPeriod $period, ?int $userId = null): array
    {
        $adjustments = $this->adjustments->createdBetween($period->from, $period->until, $userId);
        if ($adjustments === []) {
            return [];
        }

        $events = [];
        foreach ($this->punches->findMany(array_values(array_filter(array_map(fn (Adjustment $a) => $a->punchEventId, $adjustments)))) as $punch) {
            /** @var Punch $punch */
            $events[(int) $punch->id] = $punch;
        }
        $added = $this->adjustments->findMany(array_values(array_filter(array_map(fn (Adjustment $a) => $a->targetAdjustmentId, $adjustments))));

        $people = $this->employees->findMany(array_values(array_unique(array_merge(
            array_map(fn (Adjustment $a) => $a->userId, $adjustments),
            array_map(fn (Adjustment $a) => $a->createdBy, $adjustments),
        ))));

        return array_map(function (Adjustment $adjustment) use ($events, $added, $people) {
            $target = null;
            if ($adjustment->punchEventId !== null && isset($events[$adjustment->punchEventId])) {
                $event = $events[$adjustment->punchEventId];
                $target = ['type' => $event->type, 'occurred_at' => $event->occurredAt];
            } elseif ($adjustment->targetAdjustmentId !== null && isset($added[$adjustment->targetAdjustmentId])) {
                $add = $added[$adjustment->targetAdjustmentId];
                $target = ['type' => $add->type, 'occurred_at' => $add->occurredAt];
            }

            return [
                'adjustment' => $adjustment,
                'employee' => $people[$adjustment->userId]->name ?? null,
                'author' => $people[$adjustment->createdBy]->name ?? null,
                'target' => $target,
            ];
        }, $adjustments);
    }
}
