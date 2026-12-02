<?php

namespace Sd\TimeClock\Application;

use Sd\TimeClock\Domain\Clock;
use Sd\TimeClock\Domain\Exceptions\PunchRejected;
use Sd\TimeClock\Domain\Punch;
use Sd\TimeClock\Domain\PunchEventRepository;
use Sd\TimeClock\Domain\PunchType;
use Sd\TimeClock\Domain\ShiftStateMachine;

/**
 * Use case: record an employee punch stamped with server time.
 */
final class RecordPunch
{
    public function __construct(
        private readonly PunchEventRepository $punches,
        private readonly Clock $clock,
        private readonly ShiftStateMachine $stateMachine,
    ) {
    }

    /**
     * @throws PunchRejected when the punch breaks the shift rules
     */
    public function handle(int $userId, PunchType $type, ?int $deviceId = null, ?string $ip = null): Punch
    {
        $last = $this->punches->lastForUser($userId);

        $this->stateMachine->assertCanPunch($last?->type, $type);

        return $this->punches->append($userId, $type, $this->clock->now(), $deviceId, $ip);
    }
}
