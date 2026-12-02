<?php

namespace Sd\TimeClock\Domain;

use DateTimeImmutable;

/**
 * Port: append-only storage of punch adjustments.
 */
interface PunchAdjustmentRepository
{
    /**
     * Every adjustment of the employees, oldest first (id order).
     *
     * @param  list<int>  $userIds
     * @return list<Adjustment>
     */
    public function forUsers(array $userIds): array;

    /**
     * Employees with an `add` or `retime` whose time is in `from <= t < until`.
     *
     * @return list<int>
     */
    public function userIdsWithTimesBetween(DateTimeImmutable $from, DateTimeImmutable $until, ?int $userId = null): array;

    /**
     * Audit log: adjustments created in `from <= created_at < until`, newest first.
     *
     * @return list<Adjustment>
     */
    public function createdBetween(DateTimeImmutable $from, DateTimeImmutable $until, ?int $userId = null): array;

    /**
     * Adjustments by id; unknown ids are absent.
     *
     * @param  list<int>  $ids
     * @return array<int, Adjustment> keyed by id
     */
    public function findMany(array $ids): array;

    /** Stores the adjustment (its `id` is ignored) and returns it with its id. */
    public function append(Adjustment $adjustment): Adjustment;
}
