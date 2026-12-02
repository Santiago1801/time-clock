<?php

namespace Sd\TimeClock\Domain;

use DateTimeImmutable;
use DateTimeZone;

/**
 * A punch of the effective timeline: an original punch (possibly retimed,
 * voided or confirmed) or one added by an adjustment.
 */
final class EffectivePunch
{
    /**
     * @param  ?DateTimeImmutable  $originalAt  recorded time of an original punch; null when added
     * @param  list<AppliedAdjustment>  $adjustments  oldest first
     */
    public function __construct(
        public readonly PunchType $type,
        public readonly DateTimeImmutable $effectiveAt,
        public readonly PunchSource $source,
        public readonly ?int $punchEventId = null,
        public readonly ?int $adjustmentId = null,
        public readonly ?DateTimeImmutable $originalAt = null,
        public readonly bool $voided = false,
        public readonly bool $needsReview = false,
        public readonly array $adjustments = [],
    ) {
    }

    public static function fromPunch(Punch $punch): self
    {
        return new self(
            type: $punch->type,
            effectiveAt: $punch->occurredAt,
            source: PunchSource::Original,
            punchEventId: $punch->id,
            originalAt: $punch->occurredAt,
            needsReview: $punch->status === PunchStatus::NeedsReview,
        );
    }

    /** Stable identity within a timeline: `event:{id}` or `adjustment:{id}`. */
    public function key(): string
    {
        return $this->source === PunchSource::Original
            ? 'event:'.$this->punchEventId
            : 'adjustment:'.$this->adjustmentId;
    }

    public function isRetimed(): bool
    {
        return $this->originalAt !== null && $this->originalAt->getTimestamp() !== $this->effectiveAt->getTimestamp();
    }

    /** Added, retimed or voided. A confirmation alone does not adjust. */
    public function isAdjusted(): bool
    {
        return $this->source === PunchSource::Added || $this->voided || $this->isRetimed();
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    public function with(array $changes): self
    {
        return new self(
            type: $changes['type'] ?? $this->type,
            effectiveAt: $changes['effectiveAt'] ?? $this->effectiveAt,
            source: $this->source,
            punchEventId: $this->punchEventId,
            adjustmentId: $this->adjustmentId,
            originalAt: $this->originalAt,
            voided: $changes['voided'] ?? $this->voided,
            needsReview: $changes['needsReview'] ?? $this->needsReview,
            adjustments: $changes['adjustments'] ?? $this->adjustments,
        );
    }

    public function inZone(DateTimeZone $zone): self
    {
        return new self(
            type: $this->type,
            effectiveAt: $this->effectiveAt->setTimezone($zone),
            source: $this->source,
            punchEventId: $this->punchEventId,
            adjustmentId: $this->adjustmentId,
            originalAt: $this->originalAt?->setTimezone($zone),
            voided: $this->voided,
            needsReview: $this->needsReview,
            adjustments: array_map(fn (AppliedAdjustment $a) => $a->inZone($zone), $this->adjustments),
        );
    }

    /**
     * @param  array<int, string>  $names  author names keyed by user id
     */
    public function withAuthorNames(array $names): self
    {
        return $this->with(['adjustments' => array_map(
            fn (AppliedAdjustment $a) => $a->withAuthorName($names[$a->authorId] ?? null),
            $this->adjustments,
        )]);
    }
}
