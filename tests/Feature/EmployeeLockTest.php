<?php

namespace Sd\TimeClock\Tests\Feature;

use Closure;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Sd\TimeClock\Application\RecordPunch;
use Sd\TimeClock\Domain\EmployeeLock;
use Sd\TimeClock\Domain\PunchType;
use Sd\TimeClock\Infrastructure\DatabaseEmployeeLock;
use Sd\TimeClock\Models\PunchEvent;
use Sd\TimeClock\Tests\Support\InteractsWithTimeClock;
use Sd\TimeClock\Tests\TestCase;

final class EmployeeLockTest extends TestCase
{
    use InteractsWithTimeClock;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeClock();
    }

    #[Test]
    public function the_container_binds_the_database_lock(): void
    {
        $this->assertInstanceOf(DatabaseEmployeeLock::class, $this->app->make(EmployeeLock::class));
    }

    #[Test]
    public function record_punch_reads_and_writes_while_holding_the_employee_lock(): void
    {
        $spy = new class implements EmployeeLock
        {
            /** @var list<int> */
            public array $lockedUsers = [];

            public int $eventsWrittenInside = 0;

            public function forEmployee(int $userId, Closure $callback): mixed
            {
                $this->lockedUsers[] = $userId;
                $result = $callback();
                $this->eventsWrittenInside = PunchEvent::query()->count();

                return $result;
            }
        };
        $this->app->instance(EmployeeLock::class, $spy);

        $this->app->make(RecordPunch::class)->handle(userId: 7, type: PunchType::In);

        $this->assertSame([7], $spy->lockedUsers);
        $this->assertSame(1, $spy->eventsWrittenInside);
    }

    #[Test]
    public function the_database_lock_runs_the_callback_in_a_transaction(): void
    {
        $level = $this->app->make(DatabaseEmployeeLock::class)
            ->forEmployee(7, fn () => DB::transactionLevel());

        $this->assertGreaterThan(DB::transactionLevel(), $level);
    }

    #[Test]
    public function the_database_lock_rolls_back_when_the_callback_fails(): void
    {
        $this->employee('Ana', 'E-100');

        try {
            $this->app->make(DatabaseEmployeeLock::class)->forEmployee(1, function () {
                $this->app->make(RecordPunch::class)->handle(userId: 1, type: PunchType::In);

                throw new RuntimeException('boom');
            });
            $this->fail('Expected RuntimeException.');
        } catch (RuntimeException) {
            $this->assertDatabaseCount('punch_events', 0);
        }
    }
}
