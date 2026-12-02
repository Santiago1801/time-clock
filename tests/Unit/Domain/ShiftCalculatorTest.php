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
use Sd\TimeClock\Domain\Punch;
use Sd\TimeClock\Domain\PunchStatus;
use Sd\TimeClock\Domain\PunchType;
use Sd\TimeClock\Domain\ReviewReason;
use Sd\TimeClock\Domain\ShiftCalculator;

final class ShiftCalculatorTest extends TestCase
{
    private const TZ = 'America/Costa_Rica';

    private ShiftCalculator $calculator;

    protected function setUp(): void
    {
        $this->calculator = new ShiftCalculator(openShiftReviewHours: 16);
    }

    #[Test]
    public function it_returns_no_shifts_for_no_punches(): void
    {
        $this->assertSame([], $this->calculator->calculate([], $this->at('2026-12-01 12:00')));
    }

    #[Test]
    public function it_builds_a_closed_shift_from_an_in_and_out_pair(): void
    {
        $shifts = $this->calculator->calculate([
            $this->punch(PunchType::In, '2026-12-01 08:00'),
            $this->punch(PunchType::Out, '2026-12-01 17:30'),
        ], $this->at('2026-12-01 18:00'));

        $this->assertCount(1, $shifts);
        $this->assertEquals($this->at('2026-12-01 08:00'), $shifts[0]->start);
        $this->assertEquals($this->at('2026-12-01 17:30'), $shifts[0]->end);
        $this->assertSame(570, $shifts[0]->durationMinutes);
        $this->assertTrue($shifts[0]->isClosed());
        $this->assertFalse($shifts[0]->needsReview);
    }

    #[Test]
    public function it_supports_overnight_shifts(): void
    {
        $shifts = $this->calculator->calculate([
            $this->punch(PunchType::In, '2026-12-01 22:00'),
            $this->punch(PunchType::Out, '2026-12-02 06:00'),
        ], $this->at('2026-12-02 07:00'));

        $this->assertCount(1, $shifts);
        $this->assertSame(480, $shifts[0]->durationMinutes);
    }

    #[Test]
    public function it_measures_duration_on_absolute_instants_regardless_of_timezone(): void
    {
        // In stored as UTC, out expressed in Costa Rica time: same 8h shift.
        $in = new DateTimeImmutable('2026-12-02 04:00', new DateTimeZone('UTC')); // 22:00 CR
        $out = new DateTimeImmutable('2026-12-02 06:00', new DateTimeZone(self::TZ)); // 12:00 UTC

        $shifts = $this->calculator->calculate([
            new Punch(PunchType::In, $in),
            new Punch(PunchType::Out, $out),
        ], $this->at('2026-12-02 07:00'));

        $this->assertSame(480, $shifts[0]->durationMinutes);
    }

    #[Test]
    public function it_builds_multiple_shifts_in_order(): void
    {
        $shifts = $this->calculator->calculate([
            $this->punch(PunchType::In, '2026-12-01 08:00'),
            $this->punch(PunchType::Out, '2026-12-01 12:00'),
            $this->punch(PunchType::In, '2026-12-01 13:00'),
            $this->punch(PunchType::Out, '2026-12-01 17:00'),
        ], $this->at('2026-12-01 18:00'));

        $this->assertCount(2, $shifts);
        $this->assertSame(240, $shifts[0]->durationMinutes);
        $this->assertSame(240, $shifts[1]->durationMinutes);
    }

    #[Test]
    public function it_sorts_unordered_punches_by_time(): void
    {
        $shifts = $this->calculator->calculate([
            $this->punch(PunchType::Out, '2026-12-01 12:00'),
            $this->punch(PunchType::In, '2026-12-01 08:00'),
        ], $this->at('2026-12-01 18:00'));

        $this->assertCount(1, $shifts);
        $this->assertSame(240, $shifts[0]->durationMinutes);
    }

    #[Test]
    public function a_recent_open_shift_has_no_end_and_does_not_need_review(): void
    {
        $shifts = $this->calculator->calculate([
            $this->punch(PunchType::In, '2026-12-01 08:00'),
        ], $this->at('2026-12-01 12:00'));

        $this->assertCount(1, $shifts);
        $this->assertNull($shifts[0]->end);
        $this->assertNull($shifts[0]->durationMinutes);
        $this->assertFalse($shifts[0]->isClosed());
        $this->assertFalse($shifts[0]->needsReview);
    }

    #[Test]
    public function an_open_shift_exactly_at_the_review_threshold_does_not_need_review(): void
    {
        $shifts = $this->calculator->calculate([
            $this->punch(PunchType::In, '2026-12-01 08:00'),
        ], $this->at('2026-12-02 00:00'));

        $this->assertFalse($shifts[0]->needsReview);
    }

    #[Test]
    public function an_open_shift_older_than_the_review_threshold_needs_review(): void
    {
        $shifts = $this->calculator->calculate([
            $this->punch(PunchType::In, '2026-12-01 08:00'),
        ], $this->at('2026-12-02 00:01'));

        $this->assertNull($shifts[0]->end);
        $this->assertTrue($shifts[0]->needsReview);
    }

    #[Test]
    public function an_in_without_out_followed_by_another_in_is_left_open_and_flagged(): void
    {
        $shifts = $this->calculator->calculate([
            $this->punch(PunchType::In, '2026-12-01 08:00'),
            $this->punch(PunchType::In, '2026-12-01 09:00'),
            $this->punch(PunchType::Out, '2026-12-01 17:00'),
        ], $this->at('2026-12-01 18:00'));

        $this->assertCount(2, $shifts);
        $this->assertNull($shifts[0]->end);
        $this->assertTrue($shifts[0]->needsReview);
        $this->assertSame(480, $shifts[1]->durationMinutes);
    }

    #[Test]
    public function an_orphan_out_is_ignored(): void
    {
        $shifts = $this->calculator->calculate([
            $this->punch(PunchType::Out, '2026-12-01 07:00'),
            $this->punch(PunchType::In, '2026-12-01 08:00'),
            $this->punch(PunchType::Out, '2026-12-01 12:00'),
        ], $this->at('2026-12-01 18:00'));

        $this->assertCount(1, $shifts);
        $this->assertSame(240, $shifts[0]->durationMinutes);
    }

    #[Test]
    public function review_reasons_explain_why_a_shift_needs_review(): void
    {
        $shifts = $this->calculator->calculate([
            $this->punch(PunchType::In, '2026-12-01 08:00'),
            $this->punch(PunchType::In, '2026-12-01 09:00'),
        ], $this->at('2026-12-02 09:00'));

        $this->assertSame([ReviewReason::UnmatchedIn], $shifts[0]->reviewReasons);
        $this->assertSame([ReviewReason::OpenTooLong], $shifts[1]->reviewReasons);
        $this->assertTrue($shifts[1]->needsReview);
    }

    #[Test]
    public function a_shift_with_a_punch_stored_as_needs_review_is_flagged(): void
    {
        $shifts = $this->calculator->calculate([
            new Punch(PunchType::In, $this->at('2026-12-01 08:00'), id: 1),
            new Punch(PunchType::Out, $this->at('2026-12-01 16:00'), id: 2, status: PunchStatus::NeedsReview),
        ], $this->at('2026-12-01 18:00'));

        $this->assertSame([ReviewReason::FlaggedPunch], $shifts[0]->reviewReasons);
        $this->assertTrue($shifts[0]->needsReview);
        $this->assertSame(480, $shifts[0]->durationMinutes);
    }

    #[Test]
    public function it_uses_effective_punches_and_exposes_them_per_shift(): void
    {
        $timeline = EffectiveTimeline::of([
            new Punch(PunchType::In, $this->at('2026-12-01 08:30'), id: 1),
            new Punch(PunchType::Out, $this->at('2026-12-01 12:00'), id: 2),
            new Punch(PunchType::Out, $this->at('2026-12-01 16:00'), id: 3),
        ], [
            $this->adjustment(10, AdjustmentAction::Retime, eventId: 1, at: '2026-12-01 08:00'),
            $this->adjustment(11, AdjustmentAction::Void, eventId: 2),
        ]);

        $shifts = $this->calculator->calculate($timeline->all(), $this->at('2026-12-01 18:00'));

        $this->assertCount(1, $shifts);
        $this->assertEquals($this->at('2026-12-01 08:00'), $shifts[0]->start);
        $this->assertSame(480, $shifts[0]->durationMinutes);
        $this->assertTrue($shifts[0]->isAdjusted());
        $this->assertSame(['event:1', 'event:2', 'event:3'], array_map(fn (EffectivePunch $p) => $p->key(), $shifts[0]->punches));
        $this->assertSame([AdjustmentAction::Retime, AdjustmentAction::Void], array_map(fn ($a) => $a->action, $shifts[0]->adjustments()));
    }

    #[Test]
    public function a_shift_without_adjustments_is_not_adjusted(): void
    {
        $shifts = $this->calculator->calculate([
            $this->punch(PunchType::In, '2026-12-01 08:00'),
            $this->punch(PunchType::Out, '2026-12-01 09:00'),
        ], $this->at('2026-12-01 18:00'));

        $this->assertFalse($shifts[0]->isAdjusted());
        $this->assertSame([], $shifts[0]->adjustments());
        $this->assertCount(2, $shifts[0]->punches);
    }

    #[Test]
    public function a_voided_punch_before_any_shift_is_attached_to_the_next_shift(): void
    {
        $timeline = EffectiveTimeline::of([
            new Punch(PunchType::In, $this->at('2026-12-01 07:00'), id: 1),
            new Punch(PunchType::Out, $this->at('2026-12-01 07:01'), id: 2),
            new Punch(PunchType::In, $this->at('2026-12-01 08:00'), id: 3),
            new Punch(PunchType::Out, $this->at('2026-12-01 12:00'), id: 4),
        ], [
            $this->adjustment(10, AdjustmentAction::Void, eventId: 1),
            $this->adjustment(11, AdjustmentAction::Void, eventId: 2),
        ]);

        $shifts = $this->calculator->calculate($timeline->all(), $this->at('2026-12-01 18:00'));

        $this->assertCount(1, $shifts);
        $this->assertSame(['event:1', 'event:2', 'event:3', 'event:4'], array_map(fn (EffectivePunch $p) => $p->key(), $shifts[0]->punches));
        $this->assertTrue($shifts[0]->isAdjusted());
    }

    #[Test]
    public function a_confirmed_flag_no_longer_needs_review(): void
    {
        $timeline = EffectiveTimeline::of([
            new Punch(PunchType::In, $this->at('2026-12-01 08:00'), id: 1, status: PunchStatus::NeedsReview),
            new Punch(PunchType::Out, $this->at('2026-12-01 16:00'), id: 2),
        ], [$this->adjustment(10, AdjustmentAction::Confirm, eventId: 1)]);

        $shifts = $this->calculator->calculate($timeline->all(), $this->at('2026-12-01 18:00'));

        $this->assertSame([], $shifts[0]->reviewReasons);
        $this->assertFalse($shifts[0]->needsReview);
        $this->assertFalse($shifts[0]->isAdjusted());
    }

    private function adjustment(int $id, AdjustmentAction $action, ?int $eventId = null, ?string $at = null): Adjustment
    {
        return new Adjustment(
            action: $action,
            userId: 7,
            reason: 'Correction',
            createdBy: 1,
            createdAt: $this->at('2026-12-02 09:00')->modify("+{$id} seconds"),
            punchEventId: $eventId,
            occurredAt: $at === null ? null : $this->at($at),
            id: $id,
        );
    }

    private function punch(PunchType $type, string $localTime): Punch
    {
        return new Punch($type, $this->at($localTime));
    }

    private function at(string $localTime): DateTimeImmutable
    {
        return new DateTimeImmutable($localTime, new DateTimeZone(self::TZ));
    }
}
