<?php

namespace Sd\TimeClock\Domain;

use Sd\TimeClock\Domain\Exceptions\AdjustmentRejected;
use Sd\TimeClock\Domain\Exceptions\PunchRejected;

/**
 * Originals + adjustments = the punches that count. Immutable.
 *
 * Rules: only original punches can be retimed or confirmed; a punch can be
 * voided once and a voided punch cannot be corrected again; an added punch
 * can only be voided (through its `add` adjustment id). With several
 * retimes the latest wins; every adjustment stays in the punch's history.
 */
final class EffectiveTimeline
{
    /** @var int Keys for adjustments not stored yet. */
    private int $pending = 0;

    /**
     * @param  array<string, EffectivePunch>  $entries  keyed by EffectivePunch::key()
     */
    private function __construct(private array $entries)
    {
    }

    /**
     * Builds the timeline from stored data. Adjustments apply in id order;
     * one that does not apply (e.g. its target was not loaded) is skipped.
     *
     * @param  list<Punch>  $originals
     * @param  list<Adjustment>  $adjustments
     */
    public static function of(array $originals, array $adjustments): self
    {
        $entries = [];
        foreach ($originals as $punch) {
            $entry = EffectivePunch::fromPunch($punch);
            $entries[$entry->key()] = $entry;
        }

        usort($adjustments, fn (Adjustment $a, Adjustment $b) => [$a->id ?? PHP_INT_MAX, $a->createdAt] <=> [$b->id ?? PHP_INT_MAX, $b->createdAt]);

        $timeline = new self($entries);
        foreach ($adjustments as $adjustment) {
            try {
                $timeline = $timeline->apply($adjustment);
            } catch (AdjustmentRejected) {
                // Stored adjustments were validated when recorded; skip the
                // ones whose target is outside the loaded punches.
            }
        }

        return $timeline;
    }

    /**
     * @throws AdjustmentRejected when the adjustment breaks the rules
     */
    public function apply(Adjustment $adjustment): self
    {
        $next = clone $this;
        $applied = AppliedAdjustment::of($adjustment);

        if ($adjustment->action === AdjustmentAction::Add) {
            if ($adjustment->type === null || $adjustment->occurredAt === null) {
                throw new AdjustmentRejected(AdjustmentRejected::INCOMPLETE);
            }

            $entry = new EffectivePunch(
                type: $adjustment->type,
                effectiveAt: $adjustment->occurredAt,
                source: PunchSource::Added,
                adjustmentId: $adjustment->id,
                adjustments: [$applied],
            );
            $key = $adjustment->id === null ? 'pending:'.(++$next->pending) : $entry->key();
            $next->entries[$key] = $entry;

            return $next;
        }

        [$key, $entry] = $this->target($adjustment);

        $next->entries[$key] = match ($adjustment->action) {
            AdjustmentAction::Void => $this->void($entry, $applied),
            AdjustmentAction::Retime => $this->retime($entry, $applied, $adjustment),
            AdjustmentAction::Confirm => $this->confirm($entry, $applied),
        };

        return $next;
    }

    /**
     * Punches that count (voided ones excluded), by effective time.
     *
     * @return list<EffectivePunch>
     */
    public function punches(): array
    {
        return array_values(array_filter($this->all(), fn (EffectivePunch $p) => ! $p->voided));
    }

    /**
     * Every punch, voided ones included, by effective time.
     *
     * @return list<EffectivePunch>
     */
    public function all(): array
    {
        $punches = array_values($this->entries);
        usort($punches, [self::class, 'compare']);

        return $punches;
    }

    public function original(int $punchEventId): ?EffectivePunch
    {
        return $this->entries['event:'.$punchEventId] ?? null;
    }

    public function added(int $adjustmentId): ?EffectivePunch
    {
        return $this->entries['adjustment:'.$adjustmentId] ?? null;
    }

    /**
     * Sequence breaks per the shift rules (no double `in`, no `out`
     * without `in`), as `{key}:{double_in|out_without_in}`.
     *
     * @return list<string>
     */
    public function violations(): array
    {
        $stateMachine = new ShiftStateMachine();
        $violations = [];
        $last = null;

        foreach ($this->punches() as $punch) {
            try {
                $stateMachine->assertCanPunch($last, $punch->type);
            } catch (PunchRejected) {
                $violations[] = $punch->key().':'.($punch->type === PunchType::In ? 'double_in' : 'out_without_in');
            }
            $last = $punch->type;
        }

        return $violations;
    }

    /** Order of the timeline: effective time, then originals before added, then id. */
    public static function compare(EffectivePunch $a, EffectivePunch $b): int
    {
        return [$a->effectiveAt->getTimestamp(), $a->source === PunchSource::Added, $a->punchEventId ?? $a->adjustmentId ?? PHP_INT_MAX]
            <=> [$b->effectiveAt->getTimestamp(), $b->source === PunchSource::Added, $b->punchEventId ?? $b->adjustmentId ?? PHP_INT_MAX];
    }

    /**
     * @return array{string, EffectivePunch}
     */
    private function target(Adjustment $adjustment): array
    {
        if ($adjustment->punchEventId !== null && $adjustment->targetAdjustmentId === null) {
            $key = 'event:'.$adjustment->punchEventId;

            return [$key, $this->entries[$key] ?? throw new AdjustmentRejected(AdjustmentRejected::PUNCH_NOT_FOUND)];
        }

        // Only a void may target an added punch.
        if ($adjustment->action === AdjustmentAction::Void && $adjustment->punchEventId === null && $adjustment->targetAdjustmentId !== null) {
            $key = 'adjustment:'.$adjustment->targetAdjustmentId;

            return [$key, $this->entries[$key] ?? throw new AdjustmentRejected(AdjustmentRejected::ADJUSTMENT_NOT_FOUND)];
        }

        throw new AdjustmentRejected(AdjustmentRejected::INCOMPLETE);
    }

    private function void(EffectivePunch $entry, AppliedAdjustment $applied): EffectivePunch
    {
        if ($entry->voided) {
            throw new AdjustmentRejected(AdjustmentRejected::ALREADY_VOIDED);
        }

        return $entry->with(['voided' => true, 'adjustments' => [...$entry->adjustments, $applied]]);
    }

    private function retime(EffectivePunch $entry, AppliedAdjustment $applied, Adjustment $adjustment): EffectivePunch
    {
        if ($adjustment->occurredAt === null) {
            throw new AdjustmentRejected(AdjustmentRejected::INCOMPLETE);
        }
        if ($entry->voided) {
            throw new AdjustmentRejected(AdjustmentRejected::PUNCH_VOIDED);
        }

        return $entry->with(['effectiveAt' => $adjustment->occurredAt, 'adjustments' => [...$entry->adjustments, $applied]]);
    }

    private function confirm(EffectivePunch $entry, AppliedAdjustment $applied): EffectivePunch
    {
        if ($entry->voided) {
            throw new AdjustmentRejected(AdjustmentRejected::PUNCH_VOIDED);
        }
        if (! $entry->needsReview) {
            throw new AdjustmentRejected(AdjustmentRejected::NOT_FLAGGED);
        }

        return $entry->with(['needsReview' => false, 'adjustments' => [...$entry->adjustments, $applied]]);
    }
}
