<?php

namespace Sd\TimeClock\Application;

use Sd\TimeClock\Application\Exceptions\DeviceNotEnrolled;
use Sd\TimeClock\Application\Exceptions\InvalidCredentials;
use Sd\TimeClock\Application\Exceptions\PunchDenied;
use Sd\TimeClock\Application\Exceptions\TooManyAttempts;
use Sd\TimeClock\Domain\Clock;
use Sd\TimeClock\Domain\CredentialRepository;
use Sd\TimeClock\Domain\DeviceAttemptLimiter;
use Sd\TimeClock\Domain\Device;
use Sd\TimeClock\Domain\DeviceRepository;
use Sd\TimeClock\Domain\DeviceToken;
use Sd\TimeClock\Domain\EmployeeLock;
use Sd\TimeClock\Domain\Exceptions\PunchRejected;
use Sd\TimeClock\Domain\LockoutPolicy;
use Sd\TimeClock\Domain\Punch;
use Sd\TimeClock\Domain\PinHasher;
use Sd\TimeClock\Domain\PunchType;
use SensitiveParameter;
use Throwable;

/**
 * Use case: an employee punches at an enrolled kiosk with code + PIN.
 *
 * Checks, in order: device enrolled → device rate limit → employee lockout
 * → PIN → shift state. Identity comes only from the employee code, never
 * from the logged-in session.
 */
final class RecordKioskPunch
{
    public function __construct(
        private readonly DeviceRepository $devices,
        private readonly DeviceAttemptLimiter $limiter,
        private readonly CredentialRepository $credentials,
        private readonly PinHasher $hasher,
        private readonly LockoutPolicy $lockout,
        private readonly EmployeeLock $lock,
        private readonly RecordPunch $recordPunch,
        private readonly Clock $clock,
    ) {
    }

    /**
     * @throws PunchDenied when the device, rate limit, lockout or credentials refuse the punch
     * @throws PunchRejected when the punch breaks the shift rules
     */
    public function handle(
        #[SensitiveParameter] ?string $deviceToken,
        string $employeeCode,
        #[SensitiveParameter] string $pin,
        PunchType $type,
        ?string $ip = null,
    ): KioskPunch {
        $device = $this->enrolledDevice($deviceToken) ?? throw new DeviceNotEnrolled();

        if ($this->limiter->tooManyAttempts($device->id)) {
            throw new TooManyAttempts();
        }

        $credential = $this->credentials->findByEmployeeCode($employeeCode);
        if ($credential === null) {
            // Burn the same hashing time as a real check: no timing oracle.
            $this->hasher->hash($pin);

            throw $this->failed($device->id, new InvalidCredentials());
        }

        // Exceptions are returned, not thrown, so the attempt bookkeeping
        // written inside the transaction is committed.
        $outcome = $this->lock->forEmployee(
            $credential->userId,
            fn () => $this->verifyAndRecord($credential->userId, $pin, $type, $device->id, $ip),
        );

        if ($outcome instanceof PunchDenied) {
            throw $this->failed($device->id, $outcome);
        }

        if ($outcome instanceof Throwable) {
            throw $outcome;
        }

        $this->devices->markUsed($device->id, $this->clock->now());

        return new KioskPunch($outcome, $device);
    }

    /**
     * Runs while holding the employee lock.
     */
    private function verifyAndRecord(int $userId, string $pin, PunchType $type, int $deviceId, ?string $ip): Punch|Throwable
    {
        $now = $this->clock->now();
        $credential = $this->credentials->findByUserId($userId);

        if ($credential === null) {
            return new InvalidCredentials();
        }

        if ($credential->isLockedAt($now)) {
            return new TooManyAttempts();
        }

        if (! $this->hasher->check($pin, $credential->pinHash)) {
            $this->credentials->saveAttempts($this->lockout->registerFailure($credential, $now));

            return new InvalidCredentials();
        }

        if ($credential->hasFailedAttempts()) {
            $this->credentials->saveAttempts($credential->cleared());
        }

        try {
            return $this->recordPunch->handle($userId, $type, $deviceId, $ip);
        } catch (PunchRejected $rejected) {
            return $rejected;
        }
    }

    private function enrolledDevice(?string $token): ?Device
    {
        if ($token === null || $token === '') {
            return null;
        }

        return $this->devices->findEnrolledByTokenHash(DeviceToken::hash($token));
    }

    private function failed(int $deviceId, PunchDenied $denied): PunchDenied
    {
        $this->limiter->recordFailure($deviceId);

        return $denied;
    }
}
