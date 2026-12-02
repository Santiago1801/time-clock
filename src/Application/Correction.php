<?php

namespace Sd\TimeClock\Application;

use DateTimeImmutable;
use Sd\TimeClock\Domain\Adjustment;
use Sd\TimeClock\Domain\AdjustmentAction;
use Sd\TimeClock\Domain\PunchType;

/**
 * One requested change, before it becomes a stored Adjustment.
 */
final class Correction
{
    public function __construct(
        public readonly AdjustmentAction $action,
        public readonly ?int $punchEventId = null,
        public readonly ?int $adjustmentId = null,
        public readonly ?PunchType $type = null,
        public readonly ?DateTimeImmutable $occurredAt = null,
    ) {
    }

    /** A punch that was never recorded. */
    public static function add(PunchType $type, DateTimeImmutable $occurredAt): self
    {
        return new self(AdjustmentAction::Add, type: $type, occurredAt: $occurredAt);
    }

    /** Ignore an original punch. */
    public static function void(int $punchEventId): self
    {
        return new self(AdjustmentAction::Void, punchEventId: $punchEventId);
    }

    /** Undo an `add` adjustment. */
    public static function voidAdded(int $adjustmentId): self
    {
        return new self(AdjustmentAction::Void, adjustmentId: $adjustmentId);
    }

    public static function retime(int $punchEventId, DateTimeImmutable $occurredAt): self
    {
        return new self(AdjustmentAction::Retime, punchEventId: $punchEventId, occurredAt: $occurredAt);
    }

    /** Reviewed a punch stored as `needs_review`. */
    public static function confirm(int $punchEventId): self
    {
        return new self(AdjustmentAction::Confirm, punchEventId: $punchEventId);
    }

    public function toAdjustment(int $userId, string $reason, int $authorId, DateTimeImmutable $createdAt): Adjustment
    {
        return new Adjustment(
            action: $this->action,
            userId: $userId,
            reason: $reason,
            createdBy: $authorId,
            createdAt: $createdAt,
            punchEventId: $this->punchEventId,
            targetAdjustmentId: $this->adjustmentId,
            type: $this->type,
            occurredAt: $this->occurredAt,
        );
    }
}
