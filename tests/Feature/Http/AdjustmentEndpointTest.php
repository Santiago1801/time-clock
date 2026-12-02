<?php

namespace Sd\TimeClock\Tests\Feature\Http;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Sd\TimeClock\Models\PunchEvent;
use Sd\TimeClock\Tests\Support\InteractsWithTimeClock;
use Sd\TimeClock\Tests\Support\User;
use Sd\TimeClock\Tests\TestCase;

/**
 * The clock is frozen at 2026-12-02 08:00 Costa Rica (14:00 UTC).
 */
final class AdjustmentEndpointTest extends TestCase
{
    use InteractsWithTimeClock;

    private User $admin;

    private User $ana;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeClock();
        $this->admin = User::named('Admin');
        Gate::define('time-clock.admin', fn (User $user) => $user->is($this->admin));
        $this->ana = $this->employee('Ana', 'E-100');
    }

    #[Test]
    public function guests_and_non_admins_cannot_correct_or_read_the_audit(): void
    {
        $in = $this->punchAtLocal($this->ana, 'in', '2026-12-01 08:00');
        $body = ['action' => 'void', 'user_id' => $this->ana->id, 'punch_event_id' => $in->id, 'reason' => 'Test punch'];

        $this->postJson('/time-clock/adjustments', $body)->assertUnauthorized();
        $this->getJson('/time-clock/adjustments?start=2026-12-01&end=2026-12-02')->assertUnauthorized();

        $cashier = User::named('Cashier');
        $this->actingAs($cashier)->postJson('/time-clock/adjustments', $body)->assertForbidden();
        $this->actingAs($cashier)->getJson('/time-clock/adjustments?start=2026-12-01&end=2026-12-02')->assertForbidden();

        $this->assertDatabaseCount('punch_adjustments', 0);
    }

    #[Test]
    public function an_admin_adds_a_missing_punch_and_is_recorded_as_the_author(): void
    {
        $this->punchAtLocal($this->ana, 'in', '2026-12-01 08:00');

        $response = $this->actingAs($this->admin)->postJson('/time-clock/adjustments', [
            'action' => 'add',
            'user_id' => $this->ana->id,
            'type' => 'out',
            'occurred_at' => '2026-12-01T16:00',
            'reason' => '  Forgot to clock out  ',
            // Never trusted from input:
            'created_by' => 999,
            'created_at' => '2000-01-01 00:00:00',
            'id' => 50,
        ]);

        $response->assertCreated()->assertJson(['adjustments' => [[
            'action' => 'add',
            'user_id' => $this->ana->id,
            'punch_event_id' => null,
            'adjustment_id' => null,
            'type' => 'out',
            'occurred_at' => '2026-12-01T16:00:00-06:00',
            'reason' => 'Forgot to clock out',
            'created_by' => $this->admin->id,
            'created_at' => '2026-12-02T08:00:00-06:00',
        ]]]);
        $this->assertDatabaseHas('punch_adjustments', [
            'id' => 1,
            'occurred_at' => '2026-12-01 22:00:00',
            'created_by' => $this->admin->id,
            'created_at' => '2026-12-02 14:00:00',
        ]);
    }

    #[Test]
    public function several_corrections_can_be_sent_together(): void
    {
        $in = $this->punchAtLocal($this->ana, 'in', '2026-12-01 08:00');
        $out = $this->punchAtLocal($this->ana, 'out', '2026-12-01 08:01');

        $this->actingAs($this->admin)->postJson('/time-clock/adjustments', [
            'user_id' => $this->ana->id,
            'reason' => 'Test punches',
            'corrections' => [
                ['action' => 'void', 'punch_event_id' => $in->id],
                ['action' => 'void', 'punch_event_id' => $out->id],
            ],
        ])->assertCreated()->assertJsonCount(2, 'adjustments');

        $this->assertDatabaseCount('punch_adjustments', 2);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, list<string>}>
     */
    public static function invalidBodies(): iterable
    {
        $add = ['action' => 'add', 'type' => 'out', 'occurred_at' => '2026-12-01T16:00', 'reason' => 'Forgot to clock out'];

        yield 'missing reason' => [array_diff_key($add, ['reason' => 0]), ['reason']];
        yield 'short reason' => [['reason' => 'Oops'] + $add, ['reason']];
        yield 'unknown action' => [['action' => 'edit'] + $add, ['action']];
        yield 'add without type' => [array_diff_key($add, ['type' => 0]), ['type']];
        yield 'bad type' => [['type' => 'lunch'] + $add, ['type']];
        yield 'add without time' => [array_diff_key($add, ['occurred_at' => 0]), ['occurred_at']];
        yield 'bad time format' => [['occurred_at' => '01/12/2026 16:00'] + $add, ['occurred_at']];
        yield 'retime without punch' => [['action' => 'retime'] + array_diff_key($add, ['type' => 0]), ['punch_event_id']];
        yield 'confirm without punch' => [['action' => 'confirm', 'reason' => 'Reviewed it'], ['punch_event_id']];
        yield 'adjustment id outside void' => [['action' => 'retime', 'punch_event_id' => 1, 'adjustment_id' => 1] + $add, ['adjustment_id']];
        yield 'empty corrections' => [['corrections' => [], 'reason' => 'Forgot to clock out'], ['corrections']];
        yield 'invalid batch item' => [['corrections' => [['action' => 'add', 'occurred_at' => '2026-12-01T16:00']], 'reason' => 'Forgot'], ['corrections.0.type']];
    }

    #[Test]
    #[DataProvider('invalidBodies')]
    public function it_validates_the_body(array $body, array $errors): void
    {
        $this->actingAs($this->admin)
            ->postJson('/time-clock/adjustments', ['user_id' => $this->ana->id] + $body)
            ->assertStatus(422)
            ->assertJsonValidationErrors($errors);

        $this->assertDatabaseCount('punch_adjustments', 0);
    }

    #[Test]
    public function the_employee_must_exist(): void
    {
        $this->actingAs($this->admin)
            ->postJson('/time-clock/adjustments', ['action' => 'add', 'user_id' => 999, 'type' => 'in', 'occurred_at' => '2026-12-01T08:00', 'reason' => 'Forgot it'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['user_id']);
    }

    /**
     * @return iterable<string, array{string, int, string}>
     */
    public static function rejectedCorrections(): iterable
    {
        yield 'future' => ['future', 422, 'future_time'];
        yield 'too old' => ['too_old', 422, 'too_old'];
        yield 'second in' => ['second_in', 422, 'invalid_timeline'];
        yield 'other employee punch' => ['foreign', 422, 'punch_not_found'];
        yield 'void twice' => ['void_twice', 422, 'already_voided'];
        yield 'own punches' => ['self', 403, 'self_adjustment'];
    }

    #[Test]
    #[DataProvider('rejectedCorrections')]
    public function rule_violations_answer_with_a_stable_code(string $case, int $status, string $code): void
    {
        $in = $this->punchAtLocal($this->ana, 'in', '2026-12-01 08:00');
        $out = $this->punchAtLocal($this->ana, 'out', '2026-12-01 16:00');
        $luisIn = $this->punchAtLocal(User::named('Luis'), 'in', '2026-12-01 08:00');
        $this->punchAtLocal($this->admin, 'in', '2026-12-01 08:00');

        $body = match ($case) {
            'future' => ['action' => 'retime', 'user_id' => $this->ana->id, 'punch_event_id' => $out->id, 'occurred_at' => '2026-12-02T08:01'],
            'too_old' => ['action' => 'add', 'user_id' => $this->ana->id, 'type' => 'in', 'occurred_at' => '2026-09-01T08:00'],
            'second_in' => ['action' => 'add', 'user_id' => $this->ana->id, 'type' => 'in', 'occurred_at' => '2026-12-01T12:00'],
            'foreign' => ['action' => 'retime', 'user_id' => $this->ana->id, 'punch_event_id' => $luisIn->id, 'occurred_at' => '2026-12-01T07:00'],
            'void_twice' => ['user_id' => $this->ana->id, 'corrections' => [
                ['action' => 'void', 'punch_event_id' => $in->id],
                ['action' => 'void', 'punch_event_id' => $in->id],
            ]],
            'self' => ['action' => 'add', 'user_id' => $this->admin->id, 'type' => 'out', 'occurred_at' => '2026-12-01T16:00'],
        };

        $this->actingAs($this->admin)
            ->postJson('/time-clock/adjustments', $body + ['reason' => 'Admin correction'])
            ->assertStatus($status)
            ->assertJsonPath('code', $code)
            ->assertJsonStructure(['message', 'code']);

        $this->assertDatabaseCount('punch_adjustments', 0);
    }

    #[Test]
    public function the_audit_list_is_newest_first_with_who_what_when_and_why(): void
    {
        $in = $this->punchAtLocal($this->ana, 'in', '2026-12-01 08:10');
        $this->punchAtLocal($this->ana, 'out', '2026-12-01 16:00');

        $this->correctAsAdmin(['action' => 'retime', 'punch_event_id' => $in->id, 'occurred_at' => '2026-12-01T08:00', 'reason' => 'Badge reader was down']);
        $this->clock->travelTo($this->clock->now()->addMinutes(5));
        $this->correctAsAdmin(['action' => 'add', 'type' => 'in', 'occurred_at' => '2026-12-02T07:00', 'reason' => 'Forgot to clock in']);

        $this->actingAs($this->admin)
            ->getJson('/time-clock/adjustments?start=2026-12-02&end=2026-12-02')
            ->assertOk()
            ->assertJsonPath('timezone', 'America/Costa_Rica')
            ->assertJsonCount(2, 'adjustments')
            ->assertJsonPath('adjustments.0.action', 'add')
            ->assertJsonPath('adjustments.0.created_at', '2026-12-02T08:05:00-06:00')
            ->assertJsonPath('adjustments.0.target', null)
            ->assertJson(['adjustments' => [1 => [
                'action' => 'retime',
                'user_id' => $this->ana->id,
                'employee' => 'Ana',
                'punch_event_id' => $in->id,
                'occurred_at' => '2026-12-01T08:00:00-06:00',
                'reason' => 'Badge reader was down',
                'created_by' => $this->admin->id,
                'author' => 'Admin',
                'created_at' => '2026-12-02T08:00:00-06:00',
                'target' => ['type' => 'in', 'occurred_at' => '2026-12-01T08:10:00-06:00'],
            ]]]);
    }

    #[Test]
    public function the_audit_list_filters_by_employee_and_creation_date(): void
    {
        $luis = $this->employee('Luis', 'E-200');
        $this->punchAtLocal($this->ana, 'in', '2026-12-01 08:00');
        $this->punchAtLocal($luis, 'in', '2026-12-01 08:00');

        $this->correctAsAdmin(['action' => 'add', 'type' => 'out', 'occurred_at' => '2026-12-01T16:00', 'reason' => 'Forgot to clock out']);
        $this->correctAsAdmin(['action' => 'add', 'type' => 'out', 'occurred_at' => '2026-12-01T17:00', 'reason' => 'Forgot to clock out'], $luis);

        $this->actingAs($this->admin)
            ->getJson("/time-clock/adjustments?start=2026-12-02&end=2026-12-02&user_id={$luis->id}")
            ->assertOk()
            ->assertJsonCount(1, 'adjustments')
            ->assertJsonPath('adjustments.0.employee', 'Luis');

        $this->actingAs($this->admin)
            ->getJson('/time-clock/adjustments?start=2026-12-01&end=2026-12-01')
            ->assertOk()
            ->assertJsonPath('adjustments', []);

        $this->actingAs($this->admin)
            ->getJson('/time-clock/adjustments?start=2026-12-02')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['end']);
    }

    #[Test]
    public function the_report_shows_original_and_effective_times_with_the_audit_trail(): void
    {
        $in = $this->punchAtLocal($this->ana, 'in', '2026-12-01 08:10');
        $out = $this->punchAtLocal($this->ana, 'out', '2026-12-01 16:00');
        $this->correctAsAdmin(['action' => 'retime', 'punch_event_id' => $in->id, 'occurred_at' => '2026-12-01T08:00', 'reason' => 'Badge reader was down']);

        $this->actingAs($this->admin)
            ->getJson('/time-clock/report?start=2026-12-01&end=2026-12-01')
            ->assertOk()
            ->assertJsonPath('employees.0.total_minutes', 480)
            ->assertJsonPath('employees.0.shifts.0', [
                'start' => '2026-12-01T08:00:00-06:00',
                'end' => '2026-12-01T16:00:00-06:00',
                'minutes' => 480,
                'needs_review' => false,
                'review_reasons' => [],
                'adjusted' => true,
                'punches' => [
                    [
                        'punch_event_id' => $in->id, 'adjustment_id' => null, 'type' => 'in', 'source' => 'original',
                        'original_at' => '2026-12-01T08:10:00-06:00', 'effective_at' => '2026-12-01T08:00:00-06:00',
                        'adjusted' => true, 'voided' => false, 'needs_review' => false,
                    ],
                    [
                        'punch_event_id' => $out->id, 'adjustment_id' => null, 'type' => 'out', 'source' => 'original',
                        'original_at' => '2026-12-01T16:00:00-06:00', 'effective_at' => '2026-12-01T16:00:00-06:00',
                        'adjusted' => false, 'voided' => false, 'needs_review' => false,
                    ],
                ],
                'adjustments' => [[
                    'action' => 'retime',
                    'reason' => 'Badge reader was down',
                    'author' => 'Admin',
                    'created_at' => '2026-12-02T08:00:00-06:00',
                ]],
            ]);
    }

    #[Test]
    public function the_report_lists_flagged_punches_as_a_review_reason(): void
    {
        PunchEvent::query()->create([
            'user_id' => $this->ana->id,
            'type' => 'in',
            'occurred_at' => CarbonImmutable::parse('2026-12-02 07:00', 'America/Costa_Rica'),
            'status' => 'needs_review',
        ]);

        $this->actingAs($this->admin)
            ->getJson('/time-clock/report?start=2026-12-02&end=2026-12-02')
            ->assertOk()
            ->assertJsonPath('employees.0.shifts.0.needs_review', true)
            ->assertJsonPath('employees.0.shifts.0.review_reasons', ['flagged_punch'])
            ->assertJsonPath('employees.0.shifts.0.punches.0.needs_review', true);
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function correctAsAdmin(array $body, ?User $employee = null): void
    {
        $this->actingAs($this->admin)
            ->postJson('/time-clock/adjustments', $body + ['user_id' => ($employee ?? $this->ana)->id])
            ->assertCreated();
    }
}
