<?php

namespace Sd\TimeClock\Domain;

/**
 * Port: storage of employee kiosk credentials.
 */
interface CredentialRepository
{
    public function findByEmployeeCode(string $employeeCode): ?Credential;

    public function findByUserId(int $userId): ?Credential;

    /** Creates or replaces the credential; failed attempts and lock are cleared. */
    public function put(int $userId, string $employeeCode, string $pinHash): Credential;

    /** Persists only the failed-attempt counter and the lock. */
    public function saveAttempts(Credential $credential): void;
}
