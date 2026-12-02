<?php

namespace Sd\TimeClock\Application;

use Sd\TimeClock\Application\Exceptions\InvalidPin;
use Sd\TimeClock\Domain\Credential;
use Sd\TimeClock\Domain\CredentialRepository;
use Sd\TimeClock\Domain\EmployeeLock;
use Sd\TimeClock\Domain\PinHasher;
use Sd\TimeClock\Domain\PinPolicy;
use SensitiveParameter;

/**
 * Admin use cases for employee kiosk credentials.
 */
final class ManageCredentials
{
    public function __construct(
        private readonly CredentialRepository $credentials,
        private readonly PinHasher $hasher,
        private readonly PinPolicy $pinPolicy,
        private readonly EmployeeLock $lock,
    ) {
    }

    /**
     * Sets (or resets) the employee code and PIN. Clears attempts and lock.
     *
     * @throws InvalidPin
     */
    public function set(int $userId, string $employeeCode, #[SensitiveParameter] string $pin): Credential
    {
        if (! $this->pinPolicy->isValid($pin)) {
            throw new InvalidPin();
        }

        $hash = $this->hasher->hash($pin);

        return $this->lock->forEmployee(
            $userId,
            fn () => $this->credentials->put($userId, $employeeCode, $hash),
        );
    }

    /** Clears failed attempts and lock. False when the employee has no credential. */
    public function unlock(int $userId): bool
    {
        return $this->lock->forEmployee($userId, function () use ($userId) {
            $credential = $this->credentials->findByUserId($userId);
            if ($credential === null) {
                return false;
            }

            $this->credentials->saveAttempts($credential->cleared());

            return true;
        });
    }
}
