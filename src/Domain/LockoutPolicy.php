<?php

namespace Sd\TimeClock\Domain;

use DateTimeImmutable;

/**
 * Locks an employee for a while after too many consecutive wrong PINs.
 */
final class LockoutPolicy
{
    public function __construct(
        private readonly int $maxFailedAttempts = 5,
        private readonly int $lockoutMinutes = 15,
    ) {
    }

    public function registerFailure(Credential $credential, DateTimeImmutable $now): Credential
    {
        // A lock that already expired starts a fresh series of attempts.
        $previous = $credential->lockedUntil !== null && ! $credential->isLockedAt($now)
            ? 0
            : $credential->failedAttempts;

        $attempts = $previous + 1;

        $lockedUntil = $attempts >= $this->maxFailedAttempts
            ? $now->modify("+{$this->lockoutMinutes} minutes")
            : null;

        return $credential->withAttempts($attempts, $lockedUntil);
    }
}
