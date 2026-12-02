<?php

namespace Sd\TimeClock\Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\MassAssignmentException;
use PHPUnit\Framework\Attributes\Test;
use Sd\TimeClock\Domain\AdjustmentAction;
use Sd\TimeClock\Domain\PunchType;
use Sd\TimeClock\Models\Exceptions\ImmutablePunchAdjustment;
use Sd\TimeClock\Models\PunchAdjustment;
use Sd\TimeClock\Tests\TestCase;

final class PunchAdjustmentImmutabilityTest extends TestCase
{
    #[Test]
    public function it_can_be_created_and_casts_its_attributes(): void
    {
        $adjustment = $this->createAdjustment()->fresh();

        $this->assertSame(AdjustmentAction::Add, $adjustment->action);
        $this->assertSame(PunchType::Out, $adjustment->type);
        $this->assertSame('UTC', $adjustment->occurred_at->getTimezone()->getName());
        $this->assertSame('2026-12-01 22:00:00', $adjustment->occurred_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-02 14:00:00', $adjustment->created_at->format('Y-m-d H:i:s'));
        $this->assertDatabaseHas('punch_adjustments', ['id' => $adjustment->id, 'occurred_at' => '2026-12-01 22:00:00']);
    }

    #[Test]
    public function it_refuses_to_be_updated(): void
    {
        $adjustment = $this->createAdjustment();

        try {
            $adjustment->forceFill(['reason' => 'Changed my mind'])->save();
            $this->fail('Expected ImmutablePunchAdjustment.');
        } catch (ImmutablePunchAdjustment) {
            $this->assertDatabaseHas('punch_adjustments', ['id' => $adjustment->id, 'reason' => 'Forgot to clock out']);
        }
    }

    #[Test]
    public function it_refuses_to_be_deleted(): void
    {
        $adjustment = $this->createAdjustment();

        try {
            $adjustment->delete();
            $this->fail('Expected ImmutablePunchAdjustment.');
        } catch (ImmutablePunchAdjustment) {
            $this->assertDatabaseCount('punch_adjustments', 1);
        }
    }

    #[Test]
    public function nothing_is_mass_assignable(): void
    {
        $this->expectException(MassAssignmentException::class);

        new PunchAdjustment(['user_id' => 1, 'created_by' => 2, 'reason' => 'Forged']);
    }

    private function createAdjustment(): PunchAdjustment
    {
        $adjustment = new PunchAdjustment();
        $adjustment->forceFill([
            'action' => AdjustmentAction::Add,
            'user_id' => 7,
            'type' => PunchType::Out,
            'occurred_at' => CarbonImmutable::parse('2026-12-01 16:00', 'America/Costa_Rica'),
            'reason' => 'Forgot to clock out',
            'created_by' => 1,
            'created_at' => CarbonImmutable::parse('2026-12-02 14:00:00', 'UTC'),
            'updated_at' => CarbonImmutable::parse('2026-12-02 14:00:00', 'UTC'),
        ])->save();

        return $adjustment;
    }
}
