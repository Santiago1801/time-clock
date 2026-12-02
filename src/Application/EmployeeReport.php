<?php

namespace Sd\TimeClock\Application;

use Sd\TimeClock\Domain\Shift;

/**
 * One employee's shifts in a report period. Shift times are in the report
 * timezone; the total counts closed shifts only.
 */
final class EmployeeReport
{
    /**
     * @param  list<Shift>  $shifts  oldest first
     */
    public function __construct(
        public readonly int $userId,
        public readonly ?string $name,
        public readonly ?string $employeeCode,
        public readonly array $shifts,
        public readonly int $totalMinutes,
    ) {
    }
}
