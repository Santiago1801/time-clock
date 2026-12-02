<?php

namespace Sd\TimeClock\Domain;

use DateTimeImmutable;

/**
 * An append-only, audited correction of an employee's punches. Originals are
 * never edited; the effective timeline is originals + adjustments.
 *
 * - add:     `type` + `occurredAt`
 * - void:    `punchEventId` (original) or `targetAdjustmentId` (an `add`)
 * - retime:  `punchEventId` + `occurredAt`
 * - confirm: `punchEventId`
 */
final class Adjustment
{
    public function __construct(
        public readonly AdjustmentAction $action,
        public readonly int $userId,
        public readonly string $reason,
        public readonly int $createdBy,
        public readonly DateTimeImmutable $createdAt,
        public readonly ?int $punchEventId = null,
        public readonly ?int $targetAdjustmentId = null,
        public readonly ?PunchType $type = null,
        public readonly ?DateTimeImmutable $occurredAt = null,
        public readonly ?int $id = null,
    ) {
    }
}
