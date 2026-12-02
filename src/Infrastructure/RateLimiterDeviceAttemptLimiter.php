<?php

namespace Sd\TimeClock\Infrastructure;

use Illuminate\Cache\RateLimiter;
use Sd\TimeClock\Domain\DeviceAttemptLimiter;

/**
 * Laravel `RateLimiter` backed limiter: at most N failed attempts per device
 * per minute. Uses the app cache store, so it relies on wall-clock time.
 */
final class RateLimiterDeviceAttemptLimiter implements DeviceAttemptLimiter
{
    private const DECAY_SECONDS = 60;

    public function __construct(
        private readonly RateLimiter $limiter,
        private readonly int $maxAttemptsPerMinute,
    ) {
    }

    public function tooManyAttempts(int $deviceId): bool
    {
        return $this->limiter->tooManyAttempts($this->key($deviceId), $this->maxAttemptsPerMinute);
    }

    public function recordFailure(int $deviceId): void
    {
        $this->limiter->hit($this->key($deviceId), self::DECAY_SECONDS);
    }

    private function key(int $deviceId): string
    {
        return 'time-clock:device-failures:'.$deviceId;
    }
}
