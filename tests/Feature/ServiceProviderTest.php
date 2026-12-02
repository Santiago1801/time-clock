<?php

namespace Sd\TimeClock\Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Sd\TimeClock\Domain\Clock;
use Sd\TimeClock\Domain\Punch;
use Sd\TimeClock\Domain\PunchEventRepository;
use Sd\TimeClock\Domain\PunchType;
use Sd\TimeClock\Domain\ShiftCalculator;
use Sd\TimeClock\Infrastructure\EloquentPunchEventRepository;
use Sd\TimeClock\Infrastructure\SystemClock;
use Sd\TimeClock\Tests\TestCase;

final class ServiceProviderTest extends TestCase
{
    #[Test]
    public function it_merges_the_default_config(): void
    {
        $this->assertSame('App\\User', config('time-clock.user_model'));
        $this->assertSame(16, config('time-clock.open_shift_review_hours'));
        $this->assertSame(self::APP_TIMEZONE, config('time-clock.timezone'));
    }

    #[Test]
    public function it_binds_the_ports(): void
    {
        $this->assertInstanceOf(SystemClock::class, $this->app->make(Clock::class));
        $this->assertInstanceOf(EloquentPunchEventRepository::class, $this->app->make(PunchEventRepository::class));
    }

    #[Test]
    public function it_builds_the_shift_calculator_from_config(): void
    {
        config()->set('time-clock.open_shift_review_hours', 1);

        $calculator = $this->app->make(ShiftCalculator::class);
        $now = CarbonImmutable::parse('2026-12-02 14:00:00', 'UTC');
        $shifts = $calculator->calculate([
            new Punch(PunchType::In, $now->subMinutes(61)),
        ], $now);

        $this->assertTrue($shifts[0]->needsReview);
    }

    #[Test]
    public function it_loads_the_migrations(): void
    {
        $this->assertTrue(Schema::hasTable('punch_events'));
        $this->assertTrue(Schema::hasColumns('punch_events', [
            'id', 'user_id', 'type', 'occurred_at', 'device_id', 'ip', 'status', 'created_at', 'updated_at',
        ]));
    }

    #[Test]
    public function the_system_clock_returns_the_current_time_in_utc(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-02 08:00:00', self::APP_TIMEZONE));

        try {
            $now = (new SystemClock())->now();
        } finally {
            CarbonImmutable::setTestNow();
        }

        $this->assertSame('UTC', $now->getTimezone()->getName());
        $this->assertSame('2026-12-02 14:00:00', $now->format('Y-m-d H:i:s'));
    }
}
