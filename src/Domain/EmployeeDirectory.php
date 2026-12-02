<?php

namespace Sd\TimeClock\Domain;

/**
 * Port: read-only access to the consumer app's employees (its user model).
 */
interface EmployeeDirectory
{
    /**
     * @param  list<int>  $ids
     * @return array<int, Employee> keyed by id; unknown ids are absent
     */
    public function findMany(array $ids): array;

    /**
     * Employees whose name contains the term (case-insensitive where the
     * database allows), ordered by name.
     *
     * @return list<Employee>
     */
    public function search(string $term, int $limit): array;
}
