<?php

namespace Sd\TimeClock\Tests\Unit\Domain;

use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Sd\TimeClock\Domain\Adjustment;
use Sd\TimeClock\Domain\AdjustmentAction;
use Sd\TimeClock\Domain\EffectivePunch;
use Sd\TimeClock\Domain\EffectiveTimeline;
use Sd\TimeClock\Domain\Exceptions\AdjustmentRejected;
use Sd\TimeClock\Domain\Punch;
use Sd\TimeClock\Domain\PunchSource;
use Sd\TimeClock\Domain\PunchStatus;
use Sd\TimeClock\Domain\PunchType;

final class EffectiveTimelineTest extends TestCase
{
    private const TZ = 'America/Costa_Rica';

    private const EMPLOYEE = 7;

    private const ADMIN = 1;

    #[Test]
    public function without_adjustments_it_mirrors_the_originals(): void
    {
        $timeline = EffectiveTimeline::of([
            $this->original(2, PunchType::Out, '2026-12-01 16:00'),
            $this->original(1, PunchType::In, '2026-12-01 08:00'),
        ], []);

        $punches = $timeline->punches();

        $this->assertSame([1, 2], array_map(fn (EffectivePunch $p) => $p->punchEventId, $punches));
        $this->assertSame(PunchSource::Original, $punches[0]->source);
        $this->assertEquals($this->at('2026-12-01 08:00'), $punches[0]->effectiveAt);
        $this->assertEquals($this->at('2026-12-01 08:00'), $punches[0]->originalAt);
        $this->assertFalse($punches[0]->isAdjusted());
        $this->assertSame([], $punches[0]->adjustments);
        $this->assertSame([], $timeline->violations());
    }

    #[Test]
    public function an_add_creates_a_missing_punch(): void
    {
        $timeline = EffectiveTimeline::of(
            [$this->original(1, PunchType::In, '2026-12-01 08:00')],
            [$this->adjustment(10, AdjustmentAction::Add, type: PunchType::Out, at: '2026-12-01 16:00', reason: 'Forgot to clock out')],
        );

        $added = $timeline->punches()[1];

        $this->assertSame(PunchSource::Added, $added->source);
        $this->assertSame(PunchType::Out, $added->type);
        $this->assertSame(10, $added->adjustmentId);
        $this->assertNull($added->punchEventId);
        $this->assertNull($added->originalAt);
        $this->assertEquals($this->at('2026-12-01 16:00'), $added->effectiveAt);
        $this->assertTrue($added->isAdjusted());
        $this->assertSame(AdjustmentAction::Add, $added->adjustments[0]->action);
        $this->assertSame('Forgot to clock out', $added->adjustments[0]->reason);
        $this->assertSame(self::ADMIN, $added->adjustments[0]->authorId);
        $this->assertSame($timeline->added(10), $added);
    }

    #[Test]
    public function a_void_removes_the_punch_from_the_effective_timeline_but_keeps_it_visible(): void
    {
        $timeline = EffectiveTimeline::of([
            $this->original(1, PunchType::In, '2026-12-01 08:00'),
            $this->original(2, PunchType::Out, '2026-12-01 16:00'),
        ], [$this->adjustment(10, AdjustmentAction::Void, eventId: 2)]);

        $this->assertSame([1], array_map(fn (EffectivePunch $p) => $p->punchEventId, $timeline->punches()));

        $voided = $timeline->original(2);
        $this->assertTrue($voided->voided);
        $this->assertTrue($voided->isAdjusted());
        $this->assertCount(2, $timeline->all());
    }

    #[Test]
    public function the_latest_retime_wins_and_the_history_is_kept(): void
    {
        $timeline = EffectiveTimeline::of([$this->original(1, PunchType::In, '2026-12-01 08:30')], [
            $this->adjustment(10, AdjustmentAction::Retime, eventId: 1, at: '2026-12-01 08:00', reason: 'First fix'),
            $this->adjustment(11, AdjustmentAction::Retime, eventId: 1, at: '2026-12-01 07:55', reason: 'Second fix'),
        ]);

        $punch = $timeline->original(1);

        $this->assertEquals($this->at('2026-12-01 07:55'), $punch->effectiveAt);
        $this->assertEquals($this->at('2026-12-01 08:30'), $punch->originalAt);
        $this->assertTrue($punch->isRetimed());
        $this->assertTrue($punch->isAdjusted());
        $this->assertSame(['First fix', 'Second fix'], array_map(fn ($a) => $a->reason, $punch->adjustments));
    }

    #[Test]
    public function punches_are_ordered_by_effective_time(): void
    {
        $timeline = EffectiveTimeline::of([
            $this->original(1, PunchType::In, '2026-12-01 08:00'),
            $this->original(2, PunchType::Out, '2026-12-01 09:00'),
        ], [
            $this->adjustment(10, AdjustmentAction::Add, type: PunchType::In, at: '2026-12-01 10:00'),
            $this->adjustment(11, AdjustmentAction::Retime, eventId: 2, at: '2026-12-01 11:00'),
        ]);

        $this->assertSame(['event:1', 'adjustment:10', 'event:2'], array_map(fn (EffectivePunch $p) => $p->key(), $timeline->punches()));
    }

    #[Test]
    public function a_confirm_clears_the_stored_review_flag(): void
    {
        $flagged = [$this->original(1, PunchType::In, '2026-12-01 08:00', PunchStatus::NeedsReview)];

        $this->assertTrue(EffectiveTimeline::of($flagged, [])->original(1)->needsReview);

        $confirmed = EffectiveTimeline::of($flagged, [$this->adjustment(10, AdjustmentAction::Confirm, eventId: 1)])->original(1);

        $this->assertFalse($confirmed->needsReview);
        $this->assertFalse($confirmed->isAdjusted(), 'A confirmation does not change the timeline.');
        $this->assertSame(AdjustmentAction::Confirm, $confirmed->adjustments[0]->action);
    }

    #[Test]
    public function an_added_punch_can_be_voided_through_its_adjustment(): void
    {
        $timeline = EffectiveTimeline::of([$this->original(1, PunchType::In, '2026-12-01 08:00')], [
            $this->adjustment(10, AdjustmentAction::Add, type: PunchType::Out, at: '2026-12-01 18:00'),
            $this->adjustment(11, AdjustmentAction::Void, targetAdjustmentId: 10, reason: 'Wrong time'),
        ]);

        $this->assertSame(['event:1'], array_map(fn (EffectivePunch $p) => $p->key(), $timeline->punches()));
        $this->assertTrue($timeline->added(10)->voided);
        $this->assertCount(2, $timeline->added(10)->adjustments);
    }

    #[Test]
    public function a_voided_punch_cannot_be_retimed(): void
    {
        $timeline = EffectiveTimeline::of(
            [$this->original(1, PunchType::In, '2026-12-01 08:00')],
            [$this->adjustment(10, AdjustmentAction::Void, eventId: 1)],
        );

        $this->assertRejected(AdjustmentRejected::PUNCH_VOIDED, fn () => $timeline->apply(
            $this->adjustment(null, AdjustmentAction::Retime, eventId: 1, at: '2026-12-01 08:05'),
        ));
    }

    #[Test]
    public function a_punch_can_be_voided_only_once(): void
    {
        $timeline = EffectiveTimeline::of(
            [$this->original(1, PunchType::In, '2026-12-01 08:00')],
            [$this->adjustment(10, AdjustmentAction::Void, eventId: 1)],
        );

        $this->assertRejected(AdjustmentRejected::ALREADY_VOIDED, fn () => $timeline->apply(
            $this->adjustment(null, AdjustmentAction::Void, eventId: 1),
        ));
    }

    #[Test]
    public function only_flagged_punches_can_be_confirmed(): void
    {
        $timeline = EffectiveTimeline::of([$this->original(1, PunchType::In, '2026-12-01 08:00')], []);

        $this->assertRejected(AdjustmentRejected::NOT_FLAGGED, fn () => $timeline->apply(
            $this->adjustment(null, AdjustmentAction::Confirm, eventId: 1),
        ));
    }

    #[Test]
    public function unknown_targets_are_rejected(): void
    {
        $timeline = EffectiveTimeline::of([$this->original(1, PunchType::In, '2026-12-01 08:00')], []);

        $this->assertRejected(AdjustmentRejected::PUNCH_NOT_FOUND, fn () => $timeline->apply(
            $this->adjustment(null, AdjustmentAction::Void, eventId: 99),
        ));
        $this->assertRejected(AdjustmentRejected::ADJUSTMENT_NOT_FOUND, fn () => $timeline->apply(
            $this->adjustment(null, AdjustmentAction::Void, targetAdjustmentId: 99),
        ));
    }

    #[Test]
    public function incomplete_adjustments_are_rejected(): void
    {
        $timeline = EffectiveTimeline::of([$this->original(1, PunchType::In, '2026-12-01 08:00')], []);

        $this->assertRejected(AdjustmentRejected::INCOMPLETE, fn () => $timeline->apply(
            $this->adjustment(null, AdjustmentAction::Add, at: '2026-12-01 09:00'),
        ));
        $this->assertRejected(AdjustmentRejected::INCOMPLETE, fn () => $timeline->apply(
            $this->adjustment(null, AdjustmentAction::Retime, eventId: 1),
        ));
        $this->assertRejected(AdjustmentRejected::INCOMPLETE, fn () => $timeline->apply(
            $this->adjustment(null, AdjustmentAction::Retime, targetAdjustmentId: 1, at: '2026-12-01 09:00'),
        ));
    }

    #[Test]
    public function apply_returns_a_new_timeline_and_leaves_the_original_untouched(): void
    {
        $timeline = EffectiveTimeline::of([$this->original(1, PunchType::In, '2026-12-01 08:00')], []);

        $after = $timeline->apply($this->adjustment(null, AdjustmentAction::Add, type: PunchType::Out, at: '2026-12-01 17:00'));

        $this->assertCount(1, $timeline->punches());
        $this->assertCount(2, $after->punches());
    }

    #[Test]
    public function stored_adjustments_that_no_longer_apply_are_skipped(): void
    {
        $timeline = EffectiveTimeline::of([$this->original(1, PunchType::In, '2026-12-01 08:00')], [
            $this->adjustment(10, AdjustmentAction::Void, eventId: 1),
            $this->adjustment(11, AdjustmentAction::Retime, eventId: 1, at: '2026-12-01 08:10'),
            $this->adjustment(12, AdjustmentAction::Retime, eventId: 50, at: '2026-12-01 08:10'),
        ]);

        $this->assertSame([], $timeline->punches());
        $this->assertCount(1, $timeline->original(1)->adjustments);
    }

    #[Test]
    public function it_reports_sequence_violations(): void
    {
        $timeline = EffectiveTimeline::of([
            $this->original(1, PunchType::In, '2026-12-01 08:00'),
            $this->original(2, PunchType::Out, '2026-12-01 16:00'),
        ], [
            $this->adjustment(10, AdjustmentAction::Add, type: PunchType::In, at: '2026-12-01 12:00'),
            $this->adjustment(11, AdjustmentAction::Add, type: PunchType::Out, at: '2026-12-01 07:00'),
        ]);

        $this->assertSame(['adjustment:11:out_without_in', 'adjustment:10:double_in'], $timeline->violations());
    }

    private function original(int $id, PunchType $type, string $local, PunchStatus $status = PunchStatus::Ok): Punch
    {
        return new Punch($type, $this->at($local), id: $id, userId: self::EMPLOYEE, status: $status);
    }

    private function adjustment(
        ?int $id,
        AdjustmentAction $action,
        ?int $eventId = null,
        ?int $targetAdjustmentId = null,
        ?PunchType $type = null,
        ?string $at = null,
        string $reason = 'Correction',
    ): Adjustment {
        return new Adjustment(
            action: $action,
            userId: self::EMPLOYEE,
            reason: $reason,
            createdBy: self::ADMIN,
            createdAt: $this->at('2026-12-02 09:00'),
            punchEventId: $eventId,
            targetAdjustmentId: $targetAdjustmentId,
            type: $type,
            occurredAt: $at === null ? null : $this->at($at),
            id: $id,
        );
    }

    private function assertRejected(string $code, callable $callback): void
    {
        try {
            $callback();
            $this->fail("Expected AdjustmentRejected [{$code}].");
        } catch (AdjustmentRejected $rejected) {
            $this->assertSame($code, $rejected->errorCode);
        }
    }

    private function at(string $local): DateTimeImmutable
    {
        return new DateTimeImmutable($local, new DateTimeZone(self::TZ));
    }
}
