<?php

namespace Sd\TimeClock\Domain;

use DateTimeImmutable;

/**
 * Port: append-only storage of punch events.
 */
interface PunchEventRepository
{
    /** The most recent punch of the user, or null when there is none. */
    public function lastForUser(int $userId): ?Punch;

    public function append(
        int $userId,
        PunchType $type,
        DateTimeImmutable $occurredAt,
        ?int $deviceId = null,
        ?string $ip = null,
    ): Punch;
}
