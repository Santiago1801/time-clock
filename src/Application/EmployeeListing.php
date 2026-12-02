<?php

namespace Sd\TimeClock\Application;

use Sd\TimeClock\Domain\Clock;
use Sd\TimeClock\Domain\Credential;
use Sd\TimeClock\Domain\CredentialRepository;
use Sd\TimeClock\Domain\Employee;
use Sd\TimeClock\Domain\EmployeeDirectory;

/**
 * Admin queries: who has kiosk credentials, and employee search to assign
 * codes. Never exposes PIN hashes.
 */
final class EmployeeListing
{
    public const SEARCH_LIMIT = 20;

    public function __construct(
        private readonly CredentialRepository $credentials,
        private readonly EmployeeDirectory $employees,
        private readonly Clock $clock,
    ) {
    }

    /**
     * Ordered by name, then code.
     *
     * @return list<array{user_id: int, name: ?string, employee_code: string, failed_attempts: int, locked: bool, locked_until: ?\DateTimeImmutable}>
     */
    public function credentials(): array
    {
        $credentials = $this->credentials->all();
        $employees = $this->employees->findMany(array_map(fn (Credential $c) => $c->userId, $credentials));
        $now = $this->clock->now();

        $rows = array_map(fn (Credential $credential) => [
            'user_id' => $credential->userId,
            'name' => $employees[$credential->userId]->name ?? null,
            'employee_code' => $credential->employeeCode,
            'failed_attempts' => $credential->failedAttempts,
            'locked' => $credential->isLockedAt($now),
            'locked_until' => $credential->lockedUntil,
        ], $credentials);

        usort($rows, fn (array $a, array $b) => [mb_strtolower((string) $a['name']), $a['employee_code']]
            <=> [mb_strtolower((string) $b['name']), $b['employee_code']]);

        return $rows;
    }

    /**
     * @return list<array{id: int, name: string, employee_code: ?string}>
     */
    public function search(string $term): array
    {
        $codes = [];
        foreach ($this->credentials->all() as $credential) {
            $codes[$credential->userId] = $credential->employeeCode;
        }

        return array_map(fn (Employee $employee) => [
            'id' => $employee->id,
            'name' => $employee->name,
            'employee_code' => $codes[$employee->id] ?? null,
        ], $this->employees->search($term, self::SEARCH_LIMIT));
    }
}
