<?php

namespace Sd\TimeClock\Tests\Feature;

use PHPUnit\Framework\Attributes\Test;
use Sd\TimeClock\Application\EmployeeReport;
use Sd\TimeClock\Application\ShiftReport;
use Sd\TimeClock\Domain\Shift;
use Sd\TimeClock\Tests\Support\InteractsWithTimeClock;
use Sd\TimeClock\Tests\Support\User;
use Sd\TimeClock\Tests\TestCase;

/**
 * Wall-clock times in these tests are Costa Rica (UTC-6), the configured
 * timezone. The clock is frozen at 2026-12-02 08:00 local.
 */
final class ShiftReportTest extends TestCase
{
    use InteractsWithTimeClock;

    private User $ana;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeClock();
        $this->ana = $this->employee('Ana', 'E-100');
    }

    #[Test]
    public function it_reports_a_normal_day(): void
    {
        $this->punchAtLocal($this->ana, 'in', '2026-12-01 08:00');
        $this->punchAtLocal($this->ana, 'out', '2026-12-01 16:30');

        $report = $this->report('2026-12-01', '2026-12-01');

        $this->assertCount(1, $report);
        $this->assertSame($this->ana->id, $report[0]->userId);
        $this->assertSame('Ana', $report[0]->name);
        $this->assertSame('E-100', $report[0]->employeeCode);
        $this->assertSame(510, $report[0]->totalMinutes);
        $this->assertSame([['2026-12-01T08:00:00-06:00', '2026-12-01T16:30:00-06:00', 510, false]], $this->rows($report[0]));
    }

    #[Test]
    public function times_are_returned_in_the_configured_timezone(): void
    {
        $this->punchAtLocal($this->ana, 'in', '2026-12-01 08:00');
        $this->punchAtLocal($this->ana, 'out', '2026-12-01 12:00');

        $shift = $this->report('2026-12-01', '2026-12-01')[0]->shifts[0];

        $this->assertSame('America/Costa_Rica', $shift->start->getTimezone()->getName());
        $this->assertSame('America/Costa_Rica', $shift->end->getTimezone()->getName());
    }

    #[Test]
    public function days_are_grouped_by_local_date_not_utc_date(): void
    {
        // 23:00 on Dec 1 in Costa Rica is already Dec 2 in UTC.
        $this->punchAtLocal($this->ana, 'in', '2026-12-01 23:00');
        $this->punchAtLocal($this->ana, 'out', '2026-12-01 23:30');

        $this->assertCount(1, $this->report('2026-12-01', '2026-12-01'));
        $this->assertSame([], $this->report('2026-12-02', '2026-12-02'));
    }

    #[Test]
    public function an_overnight_shift_that_starts_inside_the_range_is_included_whole(): void
    {
        $this->punchAtLocal($this->ana, 'in', '2026-12-01 22:00');
        $this->punchAtLocal($this->ana, 'out', '2026-12-02 06:00');

        $report = $this->report('2026-12-01', '2026-12-01');

        $this->assertSame([['2026-12-01T22:00:00-06:00', '2026-12-02T06:00:00-06:00', 480, false]], $this->rows($report[0]));
        $this->assertSame(480, $report[0]->totalMinutes);
    }

    #[Test]
    public function an_overnight_shift_that_starts_before_the_range_is_excluded(): void
    {
        $this->punchAtLocal($this->ana, 'in', '2026-11-30 22:00');
        $this->punchAtLocal($this->ana, 'out', '2026-12-01 06:00');
        $this->punchAtLocal($this->ana, 'in', '2026-12-01 14:00');
        $this->punchAtLocal($this->ana, 'out', '2026-12-01 18:00');

        $report = $this->report('2026-12-01', '2026-12-01');

        $this->assertSame([['2026-12-01T14:00:00-06:00', '2026-12-01T18:00:00-06:00', 240, false]], $this->rows($report[0]));
    }

    #[Test]
    public function a_shift_left_open_and_followed_by_a_new_in_after_the_range_is_flagged(): void
    {
        $this->clock->travelTo($this->clock->now()->addDays(5));
        $this->punchAtLocal($this->ana, 'in', '2026-12-01 22:00');
        $this->punchAtLocal($this->ana, 'in', '2026-12-02 08:00');

        $report = $this->report('2026-12-01', '2026-12-01');

        $this->assertSame([['2026-12-01T22:00:00-06:00', null, null, true]], $this->rows($report[0]));
    }

    #[Test]
    public function an_open_shift_older_than_the_threshold_needs_review(): void
    {
        // Now is 2026-12-02 08:00; 24 h > 16 h.
        $this->punchAtLocal($this->ana, 'in', '2026-12-01 08:00');

        $report = $this->report('2026-12-01', '2026-12-01');

        $this->assertSame([['2026-12-01T08:00:00-06:00', null, null, true]], $this->rows($report[0]));
        $this->assertSame(0, $report[0]->totalMinutes);
    }

    #[Test]
    public function a_recent_open_shift_does_not_need_review(): void
    {
        $this->punchAtLocal($this->ana, 'in', '2026-12-02 07:00');

        $report = $this->report('2026-12-02', '2026-12-02');

        $this->assertSame([['2026-12-02T07:00:00-06:00', null, null, false]], $this->rows($report[0]));
    }

    #[Test]
    public function the_review_threshold_comes_from_config(): void
    {
        config()->set('time-clock.open_shift_review_hours', 0);
        $this->punchAtLocal($this->ana, 'in', '2026-12-02 07:00');

        $this->assertTrue($this->report('2026-12-02', '2026-12-02')[0]->shifts[0]->needsReview);
    }

    #[Test]
    public function totals_add_closed_shifts_across_days(): void
    {
        $this->punchAtLocal($this->ana, 'in', '2026-11-30 08:00');
        $this->punchAtLocal($this->ana, 'out', '2026-11-30 16:00');
        $this->punchAtLocal($this->ana, 'in', '2026-12-01 08:00');
        $this->punchAtLocal($this->ana, 'out', '2026-12-01 12:00');
        $this->punchAtLocal($this->ana, 'in', '2026-12-01 13:00');
        $this->punchAtLocal($this->ana, 'out', '2026-12-01 15:15');

        $report = $this->report('2026-11-30', '2026-12-01');

        $this->assertCount(3, $report[0]->shifts);
        $this->assertSame(480 + 240 + 135, $report[0]->totalMinutes);
    }

    #[Test]
    public function employees_are_sorted_by_name_and_can_be_filtered(): void
    {
        $zoe = $this->employee('Zoe', 'E-300');
        $luis = User::named('Luis'); // punches without a credential
        foreach ([$zoe, $luis, $this->ana] as $user) {
            $this->punchAtLocal($user, 'in', '2026-12-01 08:00');
            $this->punchAtLocal($user, 'out', '2026-12-01 09:00');
        }

        $all = $this->report('2026-12-01', '2026-12-01');
        $this->assertSame(['Ana', 'Luis', 'Zoe'], array_map(fn (EmployeeReport $e) => $e->name, $all));
        $this->assertNull($all[1]->employeeCode);

        $onlyZoe = $this->report('2026-12-01', '2026-12-01', $zoe->id);
        $this->assertCount(1, $onlyZoe);
        $this->assertSame($zoe->id, $onlyZoe[0]->userId);
    }

    #[Test]
    public function a_range_without_punches_is_empty(): void
    {
        $this->punchAtLocal($this->ana, 'in', '2026-12-01 08:00');
        $this->punchAtLocal($this->ana, 'out', '2026-12-01 09:00');

        $this->assertSame([], $this->report('2026-11-01', '2026-11-30'));
        $this->assertSame([], $this->report('2026-12-01', '2026-12-01', User::named('Nobody')->id));
    }

    #[Test]
    public function an_orphan_out_inside_the_range_produces_no_shift(): void
    {
        $this->punchAtLocal($this->ana, 'out', '2026-12-01 06:00');

        $this->assertSame([], $this->report('2026-12-01', '2026-12-01'));
    }

    /**
     * @return list<EmployeeReport>
     */
    private function report(string $start, string $end, ?int $userId = null): array
    {
        return $this->app->make(ShiftReport::class)->forDates($start, $end, $userId);
    }

    /**
     * @return list<array{?string, ?string, ?int, bool}>
     */
    private function rows(EmployeeReport $employee): array
    {
        return array_map(fn (Shift $shift) => [
            $shift->start->format(DATE_ATOM),
            $shift->end?->format(DATE_ATOM),
            $shift->durationMinutes,
            $shift->needsReview,
        ], $employee->shifts);
    }
}
