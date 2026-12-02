<?php

namespace Sd\TimeClock\Tests\Feature;

use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\Test;
use Sd\TimeClock\Domain\PunchStatus;
use Sd\TimeClock\Domain\PunchType;
use Sd\TimeClock\Models\Exceptions\ImmutablePunchEvent;
use Sd\TimeClock\Models\PunchEvent;
use Sd\TimeClock\Tests\TestCase;

final class PunchEventImmutabilityTest extends TestCase
{
    #[Test]
    public function it_can_be_created_and_casts_its_attributes(): void
    {
        $event = $this->createEvent();

        $this->assertSame(PunchType::In, $event->fresh()->type);
        $this->assertSame(PunchStatus::Ok, $event->fresh()->status);
    }

    #[Test]
    public function it_refuses_to_be_updated(): void
    {
        $event = $this->createEvent();

        $this->expectException(ImmutablePunchEvent::class);

        $event->update(['type' => PunchType::Out]);
    }

    #[Test]
    public function it_refuses_to_be_saved_after_modification(): void
    {
        $event = $this->createEvent();
        $event->ip = '198.51.100.1';

        try {
            $event->save();
            $this->fail('Expected ImmutablePunchEvent.');
        } catch (ImmutablePunchEvent) {
            $this->assertDatabaseHas('punch_events', ['id' => $event->id, 'ip' => null]);
        }
    }

    #[Test]
    public function it_refuses_to_be_deleted(): void
    {
        $event = $this->createEvent();

        try {
            $event->delete();
            $this->fail('Expected ImmutablePunchEvent.');
        } catch (ImmutablePunchEvent) {
            $this->assertDatabaseCount('punch_events', 1);
        }
    }

    #[Test]
    public function it_only_mass_assigns_the_fillable_columns(): void
    {
        $event = new PunchEvent(['id' => 999, 'user_id' => 1, 'created_at' => '2000-01-01 00:00:00']);

        $this->assertNull($event->id);
        $this->assertNull($event->created_at);
        $this->assertSame(1, $event->user_id);
    }

    private function createEvent(): PunchEvent
    {
        return PunchEvent::create([
            'user_id' => 1,
            'type' => PunchType::In,
            'occurred_at' => CarbonImmutable::parse('2026-12-02 14:00:00', 'UTC'),
        ]);
    }
}
