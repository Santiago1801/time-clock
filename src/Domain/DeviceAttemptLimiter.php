<?php

namespace Sd\TimeClock\Domain;

/**
 * Port: throttles failed punch attempts coming from one device.
 */
interface DeviceAttemptLimiter
{
    public function tooManyAttempts(int $deviceId): bool;

    public function recordFailure(int $deviceId): void;
}
