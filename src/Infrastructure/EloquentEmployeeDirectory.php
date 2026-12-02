<?php

namespace Sd\TimeClock\Infrastructure;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Sd\TimeClock\Domain\Employee;
use Sd\TimeClock\Domain\EmployeeDirectory;

/**
 * Reads employees from the configured user model (`time-clock.user_model`)
 * and its `name` attribute.
 */
final class EloquentEmployeeDirectory implements EmployeeDirectory
{
    public function findMany(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $employees = [];
        foreach ($this->query()->whereKey(array_values(array_unique($ids)))->get() as $model) {
            $employee = $this->toEmployee($model);
            $employees[$employee->id] = $employee;
        }

        return $employees;
    }

    public function search(string $term, int $limit): array
    {
        $query = $this->query();
        $term = trim($term);

        if ($term !== '') {
            // Escape LIKE wildcards so the term is matched literally. Backslash
            // is the default LIKE escape in MySQL/MariaDB and PostgreSQL;
            // SQLite has none, so it is declared there.
            $pattern = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';
            $column = $query->getModel()->qualifyColumn('name');

            if ($query->getConnection()->getDriverName() === 'sqlite') {
                $wrapped = $query->getQuery()->getGrammar()->wrap($column);
                $query->whereRaw("{$wrapped} like ? escape '\\'", [$pattern]);
            } else {
                $query->where($column, 'like', $pattern);
            }
        }

        return $query->orderBy('name')
            ->orderBy($query->getModel()->getKeyName())
            ->limit($limit)
            ->get()
            ->map(fn (Model $model) => $this->toEmployee($model))
            ->all();
    }

    /** @return Builder<Model> */
    private function query(): Builder
    {
        /** @var class-string<Model> $model */
        $model = config('time-clock.user_model');

        return $model::query();
    }

    private function toEmployee(Model $model): Employee
    {
        return new Employee((int) $model->getKey(), (string) $model->getAttribute('name'));
    }
}
