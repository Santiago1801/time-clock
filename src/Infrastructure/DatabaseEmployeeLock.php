<?php

namespace Sd\TimeClock\Infrastructure;

use Closure;
use Sd\TimeClock\Domain\EmployeeLock;
use Sd\TimeClock\Models\Credential;

/**
 * Runs the callback in a database transaction holding a row lock
 * (`SELECT ... FOR UPDATE`) on the employee's credential row, so concurrent
 * punches of the same employee are serialized.
 *
 * Employees without a credential row have nothing to lock; the kiosk flow
 * always has one. SQLite ignores `FOR UPDATE` but serializes writers anyway.
 */
final class DatabaseEmployeeLock implements EmployeeLock
{
    public function forEmployee(int $userId, Closure $callback): mixed
    {
        $model = new Credential();

        return $model->getConnection()->transaction(function () use ($model, $userId, $callback) {
            $model->newQuery()->where('user_id', $userId)->lockForUpdate()->first(['id']);

            return $callback();
        });
    }
}
