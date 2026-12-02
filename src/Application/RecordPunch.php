<?php

namespace Sd\TimeClock\Application;

use Sd\TimeClock\Domain\Clock;
use Sd\TimeClock\Domain\EmployeeLock;
use Sd\TimeClock\Domain\Exceptions\PunchRejected;
use Sd\TimeClock\Domain\Punch;
use Sd\TimeClock\Domain\PunchEventRepository;
use Sd\TimeClock\Domain\PunchType;
use Sd\TimeClock\Domain\ShiftStateMachine;

/**
 * Use case: record an employee punch stamped with server time.
 *
 * Reading the last punch, deciding and appending happen under the employee
 * lock, so two simultaneous punches of the same employee cannot both pass.
 */
final class RecordPunch
{
    public function __construct(
        private readonly PunchEventRepository $punches,
        private readonly Clock $clock,
        private readonly ShiftStateMachine $stateMachine,
        private readonly EmployeeLock $lock,
    ) {
    }

    /**
     * @throws PunchRejected when the punch breaks the shift rules
     */
    public function handle(int $userId, PunchType $type, ?int $deviceId = null, ?string $ip = null): Punch
    {
        return $this->lock->forEmployee($userId, function () use ($userId, $type, $deviceId, $ip) {
            $last = $this->punches->lastForUser($userId);

            $this->stateMachine->assertCanPunch($last?->type, $type);

            return $this->punches->append($userId, $type, $this->clock->now(), $deviceId, $ip);
        });
    }
}
