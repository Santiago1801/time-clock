<?php

namespace Sd\TimeClock\Tests\Feature\Http;

use PHPUnit\Framework\Attributes\Test;
use Sd\TimeClock\Application\ManageDevices;
use Sd\TimeClock\Models\Device;
use Sd\TimeClock\Tests\Support\InteractsWithTimeClock;
use Sd\TimeClock\Tests\Support\User;
use Sd\TimeClock\Tests\TestCase;

final class DeviceStatusTest extends TestCase
{
    use InteractsWithTimeClock;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeClock();
    }

    #[Test]
    public function an_enrolled_browser_gets_its_device_name(): void
    {
        $token = $this->enrollDevice('Front desk');

        $this->asDevice($token)
            ->getJson('/time-clock/device')
            ->assertOk()
            ->assertExactJson(['enrolled' => true, 'name' => 'Front desk']);
    }

    #[Test]
    public function a_browser_without_cookie_is_not_enrolled(): void
    {
        $this->asDevice(null)
            ->getJson('/time-clock/device')
            ->assertOk()
            ->assertExactJson(['enrolled' => false]);
    }

    #[Test]
    public function an_unknown_token_is_not_enrolled(): void
    {
        $this->enrollDevice();

        $this->asDevice('not-a-real-token')
            ->getJson('/time-clock/device')
            ->assertOk()
            ->assertExactJson(['enrolled' => false]);
    }

    #[Test]
    public function a_revoked_device_is_not_enrolled(): void
    {
        $token = $this->enrollDevice();
        $this->app->make(ManageDevices::class)->revoke(Device::query()->sole()->id);

        $this->asDevice($token)
            ->getJson('/time-clock/device')
            ->assertOk()
            ->assertExactJson(['enrolled' => false]);
    }

    #[Test]
    public function it_needs_no_login_and_ignores_the_session_user(): void
    {
        $token = $this->enrollDevice('Front desk');

        $this->actingAs(User::named('Cashier'))
            ->asDevice($token)
            ->getJson('/time-clock/device')
            ->assertOk()
            ->assertJsonPath('enrolled', true);
    }

    #[Test]
    public function it_does_not_touch_last_used_at(): void
    {
        $token = $this->enrollDevice();

        $this->asDevice($token)->getJson('/time-clock/device')->assertOk();

        $this->assertNull(Device::query()->sole()->last_used_at);
    }
}
