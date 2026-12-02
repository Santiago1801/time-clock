<?php

namespace Sd\TimeClock\Domain;

use DateTimeImmutable;
use DateTimeZone;

/**
 * An adjustment as seen on the punch it affects: what, who, why, when.
 */
final class AppliedAdjustment
{
    public function __construct(
        public readonly AdjustmentAction $action,
        public readonly string $reason,
        public readonly int $authorId,
        public readonly DateTimeImmutable $createdAt,
        public readonly ?int $id = null,
        public readonly ?string $authorName = null,
    ) {
    }

    public static function of(Adjustment $adjustment): self
    {
        return new self(
            $adjustment->action,
            $adjustment->reason,
            $adjustment->createdBy,
            $adjustment->createdAt,
            $adjustment->id,
        );
    }

    public function withAuthorName(?string $name): self
    {
        return new self($this->action, $this->reason, $this->authorId, $this->createdAt, $this->id, $name);
    }

    public function inZone(DateTimeZone $zone): self
    {
        return new self($this->action, $this->reason, $this->authorId, $this->createdAt->setTimezone($zone), $this->id, $this->authorName);
    }
}
