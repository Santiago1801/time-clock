<?php

namespace Sd\TimeClock\Tests\Feature\Http;

use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Sd\TimeClock\Tests\Support\InteractsWithTimeClock;
use Sd\TimeClock\Tests\Support\User;
use Sd\TimeClock\Tests\TestCase;

final class ReportEndpointTest extends TestCase
{
    use InteractsWithTimeClock;

    private User $admin;

    private User $ana;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeClock(); // 2026-12-02 08:00 Costa Rica
        $this->admin = User::named('Admin');
        Gate::define('time-clock.admin', fn (User $user) => $user->is($this->admin));
        $this->ana = $this->employee('Ana', 'E-100');
    }

    #[Test]
    public function it_returns_the_report_as_json(): void
    {
        $this->punchAtLocal($this->ana, 'in', '2026-12-01 22:00');
        $this->punchAtLocal($this->ana, 'out', '2026-12-02 06:00');
        $this->punchAtLocal($this->ana, 'in', '2026-12-01 08:00');
        $this->punchAtLocal($this->ana, 'out', '2026-12-01 12:30');

        $this->actingAs($this->admin)
            ->getJson('/time-clock/report?start=2026-12-01&end=2026-12-01')
            ->assertOk()
            ->assertExactJson([
                'start' => '2026-12-01',
                'end' => '2026-12-01',
                'timezone' => 'America/Costa_Rica',
                'employees' => [[
                    'user_id' => $this->ana->id,
                    'name' => 'Ana',
                    'employee_code' => 'E-100',
                    'total_minutes' => 750,
                    'shifts' => [
                        [
                            'start' => '2026-12-01T08:00:00-06:00', 'end' => '2026-12-01T12:30:00-06:00', 'minutes' => 270,
                            'needs_review' => false, 'review_reasons' => [], 'adjusted' => false, 'adjustments' => [],
                            'punches' => [$this->punchJson(3, 'in', '2026-12-01T08:00:00-06:00'), $this->punchJson(4, 'out', '2026-12-01T12:30:00-06:00')],
                        ],
                        [
                            'start' => '2026-12-01T22:00:00-06:00', 'end' => '2026-12-02T06:00:00-06:00', 'minutes' => 480,
                            'needs_review' => false, 'review_reasons' => [], 'adjusted' => false, 'adjustments' => [],
                            'punches' => [$this->punchJson(1, 'in', '2026-12-01T22:00:00-06:00'), $this->punchJson(2, 'out', '2026-12-02T06:00:00-06:00')],
                        ],
                    ],
                ]],
            ]);
    }

    #[Test]
    public function open_shifts_have_null_end_and_minutes(): void
    {
        $this->punchAtLocal($this->ana, 'in', '2026-12-01 08:00');

        $this->actingAs($this->admin)
            ->getJson('/time-clock/report?start=2026-12-01&end=2026-12-01')
            ->assertOk()
            ->assertJsonPath('employees.0.shifts.0', [
                'start' => '2026-12-01T08:00:00-06:00',
                'end' => null,
                'minutes' => null,
                'needs_review' => true,
                'review_reasons' => ['open_too_long'],
                'adjusted' => false,
                'punches' => [$this->punchJson(1, 'in', '2026-12-01T08:00:00-06:00')],
                'adjustments' => [],
            ])
            ->assertJsonPath('employees.0.total_minutes', 0);
    }

    #[Test]
    public function it_filters_by_user(): void
    {
        $luis = $this->employee('Luis', 'E-200');
        foreach ([$this->ana, $luis] as $user) {
            $this->punchAtLocal($user, 'in', '2026-12-01 08:00');
            $this->punchAtLocal($user, 'out', '2026-12-01 09:00');
        }

        $this->actingAs($this->admin)
            ->getJson("/time-clock/report?start=2026-12-01&end=2026-12-01&user_id={$luis->id}")
            ->assertOk()
            ->assertJsonCount(1, 'employees')
            ->assertJsonPath('employees.0.name', 'Luis');
    }

    #[Test]
    public function an_empty_range_returns_no_employees(): void
    {
        $this->actingAs($this->admin)
            ->getJson('/time-clock/report?start=2026-11-01&end=2026-11-30')
            ->assertOk()
            ->assertJsonPath('employees', []);
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function invalidQueries(): iterable
    {
        yield 'missing dates' => ['', ['start', 'end']];
        yield 'bad format' => ['start=01/12/2026&end=2026-12-01', ['start']];
        yield 'impossible date' => ['start=2026-02-30&end=2026-03-01', ['start']];
        yield 'end before start' => ['start=2026-12-02&end=2026-12-01', ['end']];
        yield 'user id not numeric' => ['start=2026-12-01&end=2026-12-01&user_id=abc', ['user_id']];
        yield 'range over 93 days' => ['start=2026-01-01&end=2026-04-04', ['end']];
    }

    #[Test]
    #[DataProvider('invalidQueries')]
    public function it_validates_the_query(string $query, array $errors): void
    {
        $this->actingAs($this->admin)
            ->getJson('/time-clock/report?'.$query)
            ->assertStatus(422)
            ->assertJsonValidationErrors($errors);
    }

    #[Test]
    public function the_longest_allowed_range_is_accepted(): void
    {
        // 2026-01-01 .. 2026-04-03 is 93 days inclusive.
        $this->actingAs($this->admin)
            ->getJson('/time-clock/report?start=2026-01-01&end=2026-04-03')
            ->assertOk();
    }

    #[Test]
    public function the_maximum_range_is_configurable(): void
    {
        config()->set('time-clock.report_max_days', 7);

        $this->actingAs($this->admin)
            ->getJson('/time-clock/report?start=2026-12-01&end=2026-12-08')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['end']);

        $this->actingAs($this->admin)
            ->getJson('/time-clock/report?start=2026-12-01&end=2026-12-07')
            ->assertOk();
    }

    /**
     * @return array<string, mixed>
     */
    private function punchJson(int $id, string $type, string $at): array
    {
        return [
            'punch_event_id' => $id, 'adjustment_id' => null, 'type' => $type, 'source' => 'original',
            'original_at' => $at, 'effective_at' => $at, 'adjusted' => false, 'voided' => false, 'needs_review' => false,
        ];
    }
}
