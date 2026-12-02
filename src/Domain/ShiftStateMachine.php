<?php

namespace Sd\TimeClock\Domain;

use Sd\TimeClock\Domain\Exceptions\AlreadyClockedIn;
use Sd\TimeClock\Domain\Exceptions\NotClockedIn;

/**
 * Decides whether a requested punch is valid given the employee's last punch.
 */
final class ShiftStateMachine
{
    /**
     * @throws AlreadyClockedIn when an `in` is requested while a shift is open
     * @throws NotClockedIn when an `out` is requested without an open shift
     */
    public function assertCanPunch(?PunchType $last, PunchType $requested): void
    {
        $isOpen = $last === PunchType::In;

        if ($requested === PunchType::In && $isOpen) {
            throw new AlreadyClockedIn();
        }

        if ($requested === PunchType::Out && ! $isOpen) {
            throw new NotClockedIn();
        }
    }
}
