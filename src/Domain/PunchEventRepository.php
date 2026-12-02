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

    /**
     * Every punch of the user, oldest first.
     *
     * @return list<Punch>
     */
    public function allForUser(int $userId): array;

    /**
     * Punches by id, oldest first; unknown ids are absent.
     *
     * @param  list<int>  $ids
     * @return list<Punch>
     */
    public function findMany(array $ids): array;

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
