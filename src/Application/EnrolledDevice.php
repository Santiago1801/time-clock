<?php

namespace Sd\TimeClock\Application;

use SensitiveParameter;
use Sd\TimeClock\Domain\Device;

/**
 * Result of an enrollment. The plaintext token exists only here, once.
 */
final class EnrolledDevice
{
    public function __construct(
        public readonly Device $device,
        #[SensitiveParameter] public readonly string $token,
    ) {
    }
}
