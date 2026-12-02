<?php

namespace Sd\TimeClock\Tests\Feature;

use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\Test;
use Sd\TimeClock\Application\RecordPunch;
use Sd\TimeClock\Domain\Clock;
use Sd\TimeClock\Domain\Exceptions\AlreadyClockedIn;
use Sd\TimeClock\Domain\Exceptions\NotClockedIn;
use Sd\TimeClock\Domain\PunchStatus;
use Sd\TimeClock\Domain\PunchType;
use Sd\TimeClock\Models\PunchEvent;
use Sd\TimeClock\Tests\Support\FixedClock;
use Sd\TimeClock\Tests\TestCase;

final class RecordPunchTest extends TestCase
{
    private FixedClock $clock;

    protected function setUp(): void
    {
        parent::setUp();

        // 08:00 in Costa Rica (UTC-6) is 14:00 UTC.
        $this->clock = new FixedClock(CarbonImmutable::parse('2026-12-02 14:00:00', 'UTC'));
        $this->app->instance(Clock::class, $this->clock);
    }

    #[Test]
    public function it_persists_a_punch_stamped_with_server_time_in_utc(): void
    {
        $this->assertSame(self::APP_TIMEZONE, date_default_timezone_get(), 'Precondition: app runs in CR time.');

        $punch = $this->recordPunch()->handle(userId: 7, type: PunchType::In);

        $this->assertNotNull($punch->id);
        $this->assertSame(7, $punch->userId);
        $this->assertSame(PunchType::In, $punch->type);
        $this->assertSame(PunchStatus::Ok, $punch->status);
        $this->assertSame($this->clock->now()->getTimestamp(), $punch->occurredAt->getTimestamp());

        $this->assertDatabaseHas('punch_events', [
            'id' => $punch->id,
            'user_id' => 7,
            'type' => 'in',
            'status' => 'ok',
            'occurred_at' => '2026-12-02 14:00:00',
        ]);
    }

    #[Test]
    public function it_reads_back_the_same_instant_that_was_stored(): void
    {
        $punch = $this->recordPunch()->handle(userId: 7, type: PunchType::In);

        $event = PunchEvent::findOrFail($punch->id);

        $this->assertSame('UTC', $event->occurred_at->getTimezone()->getName());
        $this->assertTrue($event->occurred_at->equalTo($this->clock->now()));
    }

    #[Test]
    public function it_stores_device_and_ip(): void
    {
        $punch = $this->recordPunch()->handle(userId: 7, type: PunchType::In, deviceId: 3, ip: '203.0.113.9');

        $this->assertSame(3, $punch->deviceId);
        $this->assertSame('203.0.113.9', $punch->ip);
        $this->assertDatabaseHas('punch_events', ['id' => $punch->id, 'device_id' => 3, 'ip' => '203.0.113.9']);
    }

    #[Test]
    public function it_allows_clocking_out_after_clocking_in(): void
    {
        $this->recordPunch()->handle(userId: 7, type: PunchType::In);
        $this->clock->travelTo(CarbonImmutable::parse('2026-12-02 22:00:00', 'UTC'));

        $out = $this->recordPunch()->handle(userId: 7, type: PunchType::Out);

        $this->assertSame(PunchType::Out, $out->type);
        $this->assertDatabaseCount('punch_events', 2);
    }

    #[Test]
    public function it_rejects_a_double_clock_in_without_persisting(): void
    {
        $this->recordPunch()->handle(userId: 7, type: PunchType::In);

        try {
            $this->recordPunch()->handle(userId: 7, type: PunchType::In);
            $this->fail('Expected AlreadyClockedIn.');
        } catch (AlreadyClockedIn) {
            $this->assertDatabaseCount('punch_events', 1);
        }
    }

    #[Test]
    public function it_rejects_clocking_out_without_clocking_in(): void
    {
        $this->expectException(NotClockedIn::class);

        try {
            $this->recordPunch()->handle(userId: 7, type: PunchType::Out);
        } finally {
            $this->assertDatabaseCount('punch_events', 0);
        }
    }

    #[Test]
    public function it_evaluates_shift_state_per_user(): void
    {
        $this->recordPunch()->handle(userId: 7, type: PunchType::In);

        $other = $this->recordPunch()->handle(userId: 8, type: PunchType::In);

        $this->assertSame(8, $other->userId);
        $this->assertDatabaseCount('punch_events', 2);
    }

    #[Test]
    public function it_uses_the_latest_punch_to_decide(): void
    {
        $this->recordPunch()->handle(userId: 7, type: PunchType::In);
        $this->clock->travelTo(CarbonImmutable::parse('2026-12-02 22:00:00', 'UTC'));
        $this->recordPunch()->handle(userId: 7, type: PunchType::Out);
        $this->clock->travelTo(CarbonImmutable::parse('2026-12-03 14:00:00', 'UTC'));

        $again = $this->recordPunch()->handle(userId: 7, type: PunchType::In);

        $this->assertSame(PunchType::In, $again->type);
    }

    private function recordPunch(): RecordPunch
    {
        return $this->app->make(RecordPunch::class);
    }
}
