<?php

namespace Sd\TimeClock\Tests\Unit\Domain;

use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Sd\TimeClock\Domain\Credential;
use Sd\TimeClock\Domain\LockoutPolicy;

final class LockoutPolicyTest extends TestCase
{
    private DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->now = new DateTimeImmutable('2026-12-02 14:00:00', new DateTimeZone('UTC'));
    }

    #[Test]
    public function it_counts_a_failure_without_locking_below_the_limit(): void
    {
        $policy = new LockoutPolicy(maxFailedAttempts: 3, lockoutMinutes: 15);

        $after = $policy->registerFailure($this->credential(failedAttempts: 1), $this->now);

        $this->assertSame(2, $after->failedAttempts);
        $this->assertNull($after->lockedUntil);
        $this->assertFalse($after->isLockedAt($this->now));
    }

    #[Test]
    public function it_locks_when_the_limit_is_reached(): void
    {
        $policy = new LockoutPolicy(maxFailedAttempts: 3, lockoutMinutes: 15);

        $after = $policy->registerFailure($this->credential(failedAttempts: 2), $this->now);

        $this->assertSame(3, $after->failedAttempts);
        $this->assertEquals($this->now->modify('+15 minutes'), $after->lockedUntil);
        $this->assertTrue($after->isLockedAt($this->now));
        $this->assertTrue($after->isLockedAt($this->now->modify('+14 minutes')));
        $this->assertFalse($after->isLockedAt($this->now->modify('+15 minutes')));
    }

    #[Test]
    public function it_starts_counting_again_after_an_expired_lock(): void
    {
        $policy = new LockoutPolicy(maxFailedAttempts: 3, lockoutMinutes: 15);
        $expired = $this->credential(failedAttempts: 3, lockedUntil: $this->now->modify('-1 minute'));

        $after = $policy->registerFailure($expired, $this->now);

        $this->assertSame(1, $after->failedAttempts);
        $this->assertNull($after->lockedUntil);
    }

    #[Test]
    public function it_keeps_the_rest_of_the_credential(): void
    {
        $policy = new LockoutPolicy(maxFailedAttempts: 3, lockoutMinutes: 15);

        $after = $policy->registerFailure($this->credential(), $this->now);

        $this->assertSame(7, $after->userId);
        $this->assertSame('E-7', $after->employeeCode);
        $this->assertSame('hash', $after->pinHash);
    }

    #[Test]
    public function a_cleared_credential_has_no_attempts_and_no_lock(): void
    {
        $locked = $this->credential(failedAttempts: 3, lockedUntil: $this->now->modify('+5 minutes'));

        $this->assertTrue($locked->hasFailedAttempts());

        $cleared = $locked->cleared();

        $this->assertSame(0, $cleared->failedAttempts);
        $this->assertNull($cleared->lockedUntil);
        $this->assertFalse($cleared->hasFailedAttempts());
        $this->assertFalse($cleared->isLockedAt($this->now));
    }

    private function credential(int $failedAttempts = 0, ?DateTimeImmutable $lockedUntil = null): Credential
    {
        return new Credential(
            userId: 7,
            employeeCode: 'E-7',
            pinHash: 'hash',
            failedAttempts: $failedAttempts,
            lockedUntil: $lockedUntil,
        );
    }
}
