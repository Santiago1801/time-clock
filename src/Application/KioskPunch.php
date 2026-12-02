<?php

namespace Sd\TimeClock\Application;

use Sd\TimeClock\Domain\Device;
use Sd\TimeClock\Domain\Punch;

/**
 * A punch accepted at a kiosk: the stored punch and the device it came from.
 */
final class KioskPunch
{
    public function __construct(
        public readonly Punch $punch,
        public readonly Device $device,
    ) {
    }
}
