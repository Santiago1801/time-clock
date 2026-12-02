<?php

namespace Sd\TimeClock\Domain;

use DateTimeImmutable;

/**
 * An employee's kiosk credential: admin-assigned code, hashed PIN and the
 * failed-attempt state used for the lockout.
 */
final class Credential
{
    public function __construct(
        public readonly int $userId,
        public readonly string $employeeCode,
        public readonly string $pinHash,
        public readonly int $failedAttempts = 0,
        public readonly ?DateTimeImmutable $lockedUntil = null,
    ) {
    }

    public function isLockedAt(DateTimeImmutable $now): bool
    {
        return $this->lockedUntil !== null && $now < $this->lockedUntil;
    }

    public function hasFailedAttempts(): bool
    {
        return $this->failedAttempts > 0 || $this->lockedUntil !== null;
    }

    public function withAttempts(int $failedAttempts, ?DateTimeImmutable $lockedUntil): self
    {
        return new self($this->userId, $this->employeeCode, $this->pinHash, $failedAttempts, $lockedUntil);
    }

    public function cleared(): self
    {
        return $this->withAttempts(0, null);
    }
}
