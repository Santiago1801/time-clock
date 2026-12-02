<?php

namespace Sd\TimeClock\Domain;

use Closure;

/**
 * Port: serializes work on one employee (read last punch, decide, write).
 *
 * Implementations run the callback atomically while holding an exclusive
 * lock for the employee, and undo its writes if it throws.
 */
interface EmployeeLock
{
    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function forEmployee(int $userId, Closure $callback): mixed;
}
