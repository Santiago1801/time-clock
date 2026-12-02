<?php

namespace Sd\TimeClock\Tests\Support;

use Carbon\CarbonImmutable;
use Illuminate\Testing\TestResponse;
use Sd\TimeClock\Application\ManageCredentials;
use Sd\TimeClock\Application\ManageDevices;
use Sd\TimeClock\Domain\Clock;

/**
 * Shared helpers for the HTTP feature tests.
 */
trait InteractsWithTimeClock
{
    protected FixedClock $clock;

    protected function freezeClock(string $utc = '2026-12-02 14:00:00'): void
    {
        // 14:00 UTC is 08:00 in Costa Rica (UTC-6).
        $this->clock = new FixedClock(CarbonImmutable::parse($utc, 'UTC'));
        $this->app->instance(Clock::class, $this->clock);
    }

    /** Enrolls a device and returns its plaintext token. */
    protected function enrollDevice(string $name = 'Front desk'): string
    {
        return $this->app->make(ManageDevices::class)->enroll($name, null)->token;
    }

    protected function employee(string $name, string $code, string $pin = '1234'): User
    {
        $user = User::named($name);
        $this->app->make(ManageCredentials::class)->set($user->id, $code, $pin);

        return $user;
    }

    /**
     * @param  array<string, mixed>  $body
     */
    protected function punch(array $body, ?string $deviceToken): TestResponse
    {
        $this->withCredentials();
        $this->defaultCookies = $deviceToken === null ? [] : ['time_clock_device' => $deviceToken];

        return $this->postJson('/time-clock/punch', $body);
    }
}
