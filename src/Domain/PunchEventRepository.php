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

    /**
     * Punches with `from <= occurred_at < until`, oldest first.
     *
     * @return list<Punch>
     */
    public function between(DateTimeImmutable $from, DateTimeImmutable $until, ?int $userId = null): array;

    /** The user's first punch at or after the instant, or null. */
    public function firstForUserFrom(int $userId, DateTimeImmutable $from): ?Punch;

    public function append(
        int $userId,
        PunchType $type,
        DateTimeImmutable $occurredAt,
        ?int $deviceId = null,
        ?string $ip = null,
    ): Punch;
}
