<?php

namespace Sd\TimeClock\Tests\Feature;

use PHPUnit\Framework\Attributes\Test;
use Sd\TimeClock\Tests\Support\InteractsWithTimeClock;
use Sd\TimeClock\Tests\TestCase;

final class CustomRouteConfigTest extends TestCase
{
    use InteractsWithTimeClock;

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('time-clock.route_prefix', 'kiosk/clock');
        $app['config']->set('time-clock.device_cookie', 'kiosk_device');
    }

    #[Test]
    public function routes_use_the_configured_prefix_and_cookie(): void
    {
        $this->freezeClock();
        $token = $this->enrollDevice();
        $this->employee('Ana', 'E-100');

        $this->withCredentials()->defaultCookies = ['kiosk_device' => $token];
        $this->postJson('/kiosk/clock/punch', ['employee_code' => 'E-100', 'pin' => '1234', 'type' => 'in'])
            ->assertCreated();

        $this->postJson('/time-clock/punch', [])->assertNotFound();

        $this->getJson('/kiosk/clock/csrf-token')->assertOk()->assertJsonStructure(['token']);
        $this->getJson('/time-clock/csrf-token')->assertNotFound();
    }
}
