<?php

namespace Sd\TimeClock\Tests\Unit\Domain;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Sd\TimeClock\Domain\ReportPeriod;

final class ReportPeriodTest extends TestCase
{
    #[Test]
    public function it_covers_whole_local_days_as_utc_instants(): void
    {
        $period = ReportPeriod::fromLocalDates('2026-12-01', '2026-12-02', 'America/Costa_Rica');

        $this->assertSame('2026-12-01 06:00:00', $this->utc($period->from));
        $this->assertSame('2026-12-03 06:00:00', $this->utc($period->until));
        $this->assertSame(2, $period->days());
        $this->assertSame('America/Costa_Rica', $period->timezone->getName());
    }

    #[Test]
    public function a_single_day_period_lasts_one_day(): void
    {
        $period = ReportPeriod::fromLocalDates('2026-12-01', '2026-12-01', 'America/Costa_Rica');

        $this->assertSame(1, $period->days());
    }

    #[Test]
    public function the_start_is_inclusive_and_the_end_exclusive(): void
    {
        $period = ReportPeriod::fromLocalDates('2026-12-01', '2026-12-01', 'America/Costa_Rica');

        $this->assertTrue($period->contains($this->instant('2026-12-01 06:00:00')));
        $this->assertTrue($period->contains($this->instant('2026-12-02 05:59:59')));
        $this->assertFalse($period->contains($this->instant('2026-12-01 05:59:59')));
        $this->assertFalse($period->contains($this->instant('2026-12-02 06:00:00')));
    }

    #[Test]
    public function it_follows_daylight_saving_changes(): void
    {
        // New York jumps from UTC-5 to UTC-4 on 2026-03-08.
        $period = ReportPeriod::fromLocalDates('2026-03-08', '2026-03-08', 'America/New_York');

        $this->assertSame('2026-03-08 05:00:00', $this->utc($period->from));
        $this->assertSame('2026-03-09 04:00:00', $this->utc($period->until));
        $this->assertSame(1, $period->days());
    }

    #[Test]
    public function the_end_cannot_be_before_the_start(): void
    {
        $this->expectException(InvalidArgumentException::class);

        ReportPeriod::fromLocalDates('2026-12-02', '2026-12-01', 'UTC');
    }

    #[Test]
    public function dates_must_be_valid_calendar_dates(): void
    {
        $this->expectException(InvalidArgumentException::class);

        ReportPeriod::fromLocalDates('2026-02-30', '2026-03-01', 'UTC');
    }

    private function instant(string $utc): DateTimeImmutable
    {
        return new DateTimeImmutable($utc, new DateTimeZone('UTC'));
    }

    private function utc(DateTimeImmutable $instant): string
    {
        return $instant->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
}
