<?php

namespace Sd\TimeClock\Tests\Feature;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Sd\TimeClock\Application\CorrectPunches;
use Sd\TimeClock\Application\Correction;
use Sd\TimeClock\Domain\Adjustment;
use Sd\TimeClock\Domain\AdjustmentAction;
use Sd\TimeClock\Domain\EmployeeLock;
use Sd\TimeClock\Domain\Exceptions\AdjustmentRejected;
use Sd\TimeClock\Domain\PunchType;
use Sd\TimeClock\Models\PunchAdjustment;
use Sd\TimeClock\Models\PunchEvent;
use Sd\TimeClock\Tests\Support\InteractsWithTimeClock;
use Sd\TimeClock\Tests\Support\User;
use Sd\TimeClock\Tests\TestCase;

/**
 * The clock is frozen at 2026-12-02 08:00 Costa Rica (14:00 UTC).
 */
final class CorrectPunchesTest extends TestCase
{
    use InteractsWithTimeClock;

    private User $admin;

    private User $ana;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeClock();
        $this->admin = User::named('Admin');
        $this->ana = $this->employee('Ana', 'E-100');
    }

    #[Test]
    public function it_records_a_missing_punch_as_an_audited_adjustment(): void
    {
        $this->punchAtLocal($this->ana, 'in', '2026-12-01 08:00');

        $stored = $this->correct([Correction::add(PunchType::Out, $this->local('2026-12-01 16:00'))], 'Forgot to clock out');

        $this->assertCount(1, $stored);
        $this->assertInstanceOf(Adjustment::class, $stored[0]);
        $this->assertNotNull($stored[0]->id);
        $this->assertSame(AdjustmentAction::Add, $stored[0]->action);
        $this->assertSame($this->admin->id, $stored[0]->createdBy);
        $this->assertDatabaseHas('punch_adjustments', [
            'id' => $stored[0]->id,
            'action' => 'add',
            'user_id' => $this->ana->id,
            'punch_event_id' => null,
            'adjustment_id' => null,
            'type' => 'out',
            'occurred_at' => '2026-12-01 22:00:00',
            'reason' => 'Forgot to clock out',
            'created_by' => $this->admin->id,
            'created_at' => '2026-12-02 14:00:00',
        ]);
    }

    #[Test]
    public function originals_are_never_modified(): void
    {
        $in = $this->punchAtLocal($this->ana, 'in', '2026-12-01 08:10');
        $out = $this->punchAtLocal($this->ana, 'out', '2026-12-01 16:00');
        $before = DB::table('punch_events')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();

        $this->correct([Correction::retime($in->id, $this->local('2026-12-01 08:00'))]);
        $this->correct([Correction::void($out->id), Correction::add(PunchType::Out, $this->local('2026-12-01 17:00'))]);

        $after = DB::table('punch_events')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
        $this->assertSame($before, $after);
        $this->assertDatabaseCount('punch_adjustments', 3);
    }

    #[Test]
    public function a_reason_is_required(): void
    {
        $this->punchAtLocal($this->ana, 'in', '2026-12-01 08:00');
        $add = [Correction::add(PunchType::Out, $this->local('2026-12-01 16:00'))];

        $this->assertRejected(AdjustmentRejected::REASON_TOO_SHORT, fn () => $this->correct($add, '   '));
        $this->assertRejected(AdjustmentRejected::REASON_TOO_SHORT, fn () => $this->correct($add, 'Oops'));

        config()->set('time-clock.adjustment_reason_min_length', 20);
        $this->assertRejected(AdjustmentRejected::REASON_TOO_SHORT, fn () => $this->correct($add, 'Forgot to clock out'));
        $this->assertDatabaseCount('punch_adjustments', 0);
    }

    #[Test]
    public function the_time_cannot_be_in_the_future(): void
    {
        $this->punchAtLocal($this->ana, 'in', '2026-12-02 07:00');

        $this->assertRejected(AdjustmentRejected::FUTURE_TIME, fn () => $this->correct([
            Correction::add(PunchType::Out, $this->local('2026-12-02 08:01')),
        ]));

        $this->correct([Correction::add(PunchType::Out, $this->local('2026-12-02 08:00'))]);
        $this->assertDatabaseCount('punch_adjustments', 1);
    }

    #[Test]
    public function the_time_cannot_be_older_than_the_configured_age(): void
    {
        // 62 days before 2026-12-02 08:00 is 2026-10-01 08:00.
        $this->assertRejected(AdjustmentRejected::TOO_OLD, fn () => $this->correct([
            Correction::add(PunchType::In, $this->local('2026-10-01 07:59')),
            Correction::add(PunchType::Out, $this->local('2026-10-01 09:00')),
        ]));

        $this->correct([
            Correction::add(PunchType::In, $this->local('2026-10-01 08:00')),
            Correction::add(PunchType::Out, $this->local('2026-10-01 09:00')),
        ]);

        config()->set('time-clock.adjustment_max_age_days', 7);
        $this->assertRejected(AdjustmentRejected::TOO_OLD, fn () => $this->correct([
            Correction::add(PunchType::In, $this->local('2026-11-20 08:00')),
            Correction::add(PunchType::Out, $this->local('2026-11-20 09:00')),
        ]));
    }

    #[Test]
    public function punches_older_than_the_configured_age_cannot_be_voided_or_retimed(): void
    {
        $in = $this->punchAtLocal($this->ana, 'in', '2026-09-01 08:00');
        $out = $this->punchAtLocal($this->ana, 'out', '2026-09-01 16:00');

        $this->assertRejected(AdjustmentRejected::TOO_OLD, fn () => $this->correct([Correction::void($in->id), Correction::void($out->id)]));
        $this->assertRejected(AdjustmentRejected::TOO_OLD, fn () => $this->correct([Correction::retime($out->id, $this->local('2026-11-01 08:00'))]));
    }

    #[Test]
    public function the_resulting_timeline_must_follow_the_shift_rules(): void
    {
        $this->punchAtLocal($this->ana, 'in', '2026-12-01 08:00');
        $out = $this->punchAtLocal($this->ana, 'out', '2026-12-01 16:00');

        // A second `in` inside the shift.
        $this->assertRejected(AdjustmentRejected::INVALID_TIMELINE, fn () => $this->correct([
            Correction::add(PunchType::In, $this->local('2026-12-01 12:00')),
        ]));
        // An `out` without `in`.
        $this->assertRejected(AdjustmentRejected::INVALID_TIMELINE, fn () => $this->correct([
            Correction::add(PunchType::Out, $this->local('2026-12-01 18:00')),
        ]));
        // Moving the `out` before the `in`.
        $this->assertRejected(AdjustmentRejected::INVALID_TIMELINE, fn () => $this->correct([
            Correction::retime($out->id, $this->local('2026-12-01 07:00')),
        ]));

        $this->assertDatabaseCount('punch_adjustments', 0);
    }

    #[Test]
    public function several_corrections_are_validated_together(): void
    {
        $in = $this->punchAtLocal($this->ana, 'in', '2026-12-01 08:00');
        $out = $this->punchAtLocal($this->ana, 'out', '2026-12-01 08:01');
        $this->punchAtLocal($this->ana, 'in', '2026-12-01 09:00');
        $this->punchAtLocal($this->ana, 'out', '2026-12-01 17:00');

        // Voiding only the test `in` leaves an orphan `out`.
        $this->assertRejected(AdjustmentRejected::INVALID_TIMELINE, fn () => $this->correct([Correction::void($in->id)]));

        $this->correct([Correction::void($in->id), Correction::void($out->id)], 'Test punch by mistake');

        // A missing day: `in` and `out` together.
        $this->correct([
            Correction::add(PunchType::In, $this->local('2026-11-30 08:00')),
            Correction::add(PunchType::Out, $this->local('2026-11-30 16:00')),
        ]);

        $this->assertDatabaseCount('punch_adjustments', 4);
    }

    #[Test]
    public function existing_sequence_problems_do_not_block_unrelated_corrections(): void
    {
        // Stored directly, bypassing the kiosk rules.
        $this->punchAtLocal($this->ana, 'in', '2026-12-01 08:00');
        $this->punchAtLocal($this->ana, 'in', '2026-12-01 09:00');

        $this->correct([Correction::add(PunchType::Out, $this->local('2026-12-01 17:00'))]);

        $this->assertDatabaseCount('punch_adjustments', 1);
    }

    #[Test]
    public function the_punch_must_belong_to_the_employee(): void
    {
        $luis = $this->employee('Luis', 'E-200');
        $luisIn = $this->punchAtLocal($luis, 'in', '2026-12-01 08:00');
        $luisAdd = $this->app->make(CorrectPunches::class)->handle(
            $luis->id, $this->admin->id, 'Forgot to clock out', [Correction::add(PunchType::Out, $this->local('2026-12-01 16:00'))],
        )[0];

        $this->assertRejected(AdjustmentRejected::PUNCH_NOT_FOUND, fn () => $this->correct([Correction::retime($luisIn->id, $this->local('2026-12-01 07:00'))]));
        $this->assertRejected(AdjustmentRejected::ADJUSTMENT_NOT_FOUND, fn () => $this->correct([Correction::voidAdded($luisAdd->id)]));
    }

    #[Test]
    public function a_voided_punch_cannot_be_retimed_and_an_add_can_be_undone(): void
    {
        $in = $this->punchAtLocal($this->ana, 'in', '2026-12-01 08:00');
        $added = $this->correct([Correction::add(PunchType::Out, $this->local('2026-12-01 18:00'))])[0];

        $this->correct([Correction::voidAdded($added->id)], 'Wrong out time');
        $this->correct([Correction::add(PunchType::Out, $this->local('2026-12-01 16:00'))]);

        $this->correct([Correction::void($in->id), Correction::voidAdded($added->id + 2)]);
        $this->assertRejected(AdjustmentRejected::PUNCH_VOIDED, fn () => $this->correct([
            Correction::retime($in->id, $this->local('2026-12-01 07:00')),
        ]));
        $this->assertRejected(AdjustmentRejected::ALREADY_VOIDED, fn () => $this->correct([Correction::voidAdded($added->id)]));
    }

    #[Test]
    public function only_flagged_punches_can_be_confirmed(): void
    {
        $in = $this->punchAtLocal($this->ana, 'in', '2026-12-01 08:00');
        $flagged = PunchEvent::query()->create([
            'user_id' => $this->ana->id,
            'type' => 'out',
            'occurred_at' => CarbonImmutable::parse('2026-12-01 16:00', 'America/Costa_Rica'),
            'status' => 'needs_review',
        ]);

        $this->assertRejected(AdjustmentRejected::NOT_FLAGGED, fn () => $this->correct([Correction::confirm($in->id)]));

        $this->correct([Correction::confirm($flagged->id)], 'Checked with the manager');
        $this->assertDatabaseHas('punch_adjustments', ['action' => 'confirm', 'punch_event_id' => $flagged->id]);
        $this->assertDatabaseHas('punch_events', ['id' => $flagged->id, 'status' => 'needs_review']);
        $this->assertRejected(AdjustmentRejected::NOT_FLAGGED, fn () => $this->correct([Correction::confirm($flagged->id)]));
    }

    #[Test]
    public function admins_cannot_correct_their_own_punches_by_default(): void
    {
        $this->punchAtLocal($this->admin, 'in', '2026-12-01 08:00');
        $add = [Correction::add(PunchType::Out, $this->local('2026-12-01 16:00'))];
        $service = fn () => $this->app->make(CorrectPunches::class)->handle($this->admin->id, $this->admin->id, 'Forgot to clock out', $add);

        $this->assertRejected(AdjustmentRejected::SELF_ADJUSTMENT, $service);
        $this->assertDatabaseCount('punch_adjustments', 0);

        config()->set('time-clock.allow_self_adjustment', true);
        $service();
        $this->assertDatabaseCount('punch_adjustments', 1);
    }

    #[Test]
    public function it_validates_and_writes_while_holding_the_employee_lock(): void
    {
        $this->punchAtLocal($this->ana, 'in', '2026-12-01 08:00');
        $spy = new class implements EmployeeLock
        {
            /** @var list<int> */
            public array $lockedUsers = [];

            public int $writtenInside = 0;

            public function forEmployee(int $userId, Closure $callback): mixed
            {
                $this->lockedUsers[] = $userId;
                $result = $callback();
                $this->writtenInside = PunchAdjustment::query()->count();

                return $result;
            }
        };
        $this->app->instance(EmployeeLock::class, $spy);

        $this->correct([Correction::add(PunchType::Out, $this->local('2026-12-01 16:00'))]);

        $this->assertSame([$this->ana->id], $spy->lockedUsers);
        $this->assertSame(1, $spy->writtenInside);
    }

    #[Test]
    public function at_least_one_correction_is_required(): void
    {
        $this->assertRejected(AdjustmentRejected::INCOMPLETE, fn () => $this->correct([]));
    }

    /**
     * @param  list<Correction>  $corrections
     * @return list<Adjustment>
     */
    private function correct(array $corrections, string $reason = 'Admin correction'): array
    {
        return $this->app->make(CorrectPunches::class)->handle($this->ana->id, $this->admin->id, $reason, $corrections);
    }

    private function local(string $local): CarbonImmutable
    {
        return CarbonImmutable::parse($local, 'America/Costa_Rica');
    }

    private function assertRejected(string $code, Closure $callback): void
    {
        try {
            $callback();
            $this->fail("Expected AdjustmentRejected [{$code}].");
        } catch (AdjustmentRejected $rejected) {
            $this->assertSame($code, $rejected->errorCode);
        }
    }
}
