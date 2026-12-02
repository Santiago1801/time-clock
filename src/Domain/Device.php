<?php

namespace Sd\TimeClock\Domain;

use DateTimeImmutable;

/**
 * A browser enrolled by an admin to accept punches.
 */
final class Device
{
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly ?DateTimeImmutable $lastUsedAt = null,
        public readonly ?DateTimeImmutable $revokedAt = null,
        public readonly ?int $enrolledBy = null,
        public readonly ?DateTimeImmutable $createdAt = null,
    ) {
    }

    public function isRevoked(): bool
    {
        return $this->revokedAt !== null;
    }
}
