<?php

namespace Sd\TimeClock\Tests\Feature\Http;

use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\Test;
use Sd\TimeClock\Models\Device;
use Sd\TimeClock\Tests\Support\InteractsWithTimeClock;
use Sd\TimeClock\Tests\Support\User;
use Sd\TimeClock\Tests\TestCase;

final class DeviceAdminTest extends TestCase
{
    use InteractsWithTimeClock;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeClock();
        $this->admin = User::named('Admin');
        Gate::define('time-clock.admin', fn (User $user) => $user->is($this->admin));
    }

    #[Test]
    public function enrolling_stores_only_the_token_hash_and_sets_the_cookie(): void
    {
        $response = $this->actingAs($this->admin)->postJson('/time-clock/devices/enroll', ['name' => 'Front desk']);

        $response->assertCreated()
            ->assertJsonPath('device.name', 'Front desk')
            ->assertJsonPath('device.enrolled_by', $this->admin->id)
            ->assertJsonMissingPath('device.token_hash')
            ->assertCookie('time_clock_device');

        $cookie = $response->getCookie('time_clock_device');
        $token = $cookie->getValue();
        $device = Device::query()->sole();

        $this->assertGreaterThanOrEqual(80, strlen($token));
        $this->assertSame(hash('sha256', $token), $device->token_hash);
        $this->assertStringNotContainsString($token, json_encode($device->getAttributes()));
        $this->assertStringNotContainsString($token, $response->getContent());

        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('lax', $cookie->getSameSite());
        $fiveYears = 60 * 60 * 24 * 365 * 5;
        $this->assertEqualsWithDelta(time() + $fiveYears, $cookie->getExpiresTime(), 120);
    }

    #[Test]
    public function the_cookie_is_encrypted_on_the_wire(): void
    {
        $response = $this->actingAs($this->admin)->postJson('/time-clock/devices/enroll', ['name' => 'Front desk']);

        $raw = $response->getCookie('time_clock_device', decrypt: false)->getValue();

        $this->assertNotSame($response->getCookie('time_clock_device')->getValue(), $raw);
    }

    #[Test]
    public function the_enrolled_browser_can_punch(): void
    {
        $token = $this->actingAs($this->admin)
            ->postJson('/time-clock/devices/enroll', ['name' => 'Front desk'])
            ->getCookie('time_clock_device')
            ->getValue();
        $this->employee('Ana', 'E-100');

        $this->punch(['employee_code' => 'E-100', 'pin' => '1234', 'type' => 'in'], $token)->assertCreated();
    }

    #[Test]
    public function the_cookie_name_and_lifetime_are_configurable(): void
    {
        config()->set('time-clock.device_cookie', 'kiosk');
        config()->set('time-clock.device_cookie_minutes', 60);

        $response = $this->actingAs($this->admin)->postJson('/time-clock/devices/enroll', ['name' => 'Front desk']);

        $response->assertCookie('kiosk')->assertCookieMissing('time_clock_device');
        $this->assertEqualsWithDelta(time() + 3600, $response->getCookie('kiosk')->getExpiresTime(), 120);
    }

    #[Test]
    public function enrolling_requires_a_name(): void
    {
        $this->actingAs($this->admin)
            ->postJson('/time-clock/devices/enroll', ['name' => ''])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name']);

        $this->assertDatabaseCount('time_clock_devices', 0);
    }

    #[Test]
    public function it_lists_devices_without_secrets_and_flags_the_current_one(): void
    {
        $this->enrollDevice('Back office');
        $current = $this->enrollDevice('Front desk');

        $this->withCredentials()->defaultCookies = ['time_clock_device' => $current];
        $response = $this->actingAs($this->admin)->getJson('/time-clock/devices');

        $response->assertOk()
            ->assertJsonCount(2, 'devices')
            ->assertJsonPath('devices.0.name', 'Back office')
            ->assertJsonPath('devices.0.is_current', false)
            ->assertJsonPath('devices.1.name', 'Front desk')
            ->assertJsonPath('devices.1.is_current', true)
            ->assertJsonStructure(['devices' => [['id', 'name', 'last_used_at', 'revoked_at', 'enrolled_by', 'created_at', 'is_current']]]);

        $this->assertStringNotContainsString('token', $response->getContent());
    }

    #[Test]
    public function it_renames_a_device(): void
    {
        $this->enrollDevice('Old name');
        $id = Device::query()->sole()->id;

        $this->actingAs($this->admin)
            ->patchJson("/time-clock/devices/{$id}", ['name' => 'New name', 'token_hash' => 'x', 'revoked_at' => null])
            ->assertOk()
            ->assertJsonPath('device.name', 'New name');

        $device = Device::query()->sole();
        $this->assertSame('New name', $device->name);
        $this->assertNotSame('x', $device->token_hash);
    }

    #[Test]
    public function renaming_requires_a_name(): void
    {
        $this->enrollDevice();
        $id = Device::query()->sole()->id;

        $this->actingAs($this->admin)
            ->patchJson("/time-clock/devices/{$id}", ['name' => ''])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name']);
    }

    #[Test]
    public function it_revokes_a_device(): void
    {
        $token = $this->enrollDevice();
        $this->employee('Ana', 'E-100');
        $id = Device::query()->sole()->id;

        $this->actingAs($this->admin)
            ->postJson("/time-clock/devices/{$id}/revoke")
            ->assertOk()
            ->assertJsonPath('device.revoked_at', '2026-12-02T08:00:00-06:00');

        $this->assertTrue(Device::query()->sole()->revoked_at->equalTo($this->clock->now()));

        $this->punch(['employee_code' => 'E-100', 'pin' => '1234', 'type' => 'in'], $token)->assertForbidden();
    }

    #[Test]
    public function revoking_twice_keeps_the_original_revocation_time(): void
    {
        $this->enrollDevice();
        $id = Device::query()->sole()->id;

        $this->actingAs($this->admin)->postJson("/time-clock/devices/{$id}/revoke")->assertOk();
        $this->clock->travelTo($this->clock->now()->addDay());
        $this->actingAs($this->admin)->postJson("/time-clock/devices/{$id}/revoke")->assertOk();

        $this->assertSame('2026-12-02 14:00:00', Device::query()->sole()->getRawOriginal('revoked_at'));
    }

    #[Test]
    public function unknown_devices_return_404(): void
    {
        $this->actingAs($this->admin)->patchJson('/time-clock/devices/999', ['name' => 'X'])->assertNotFound();
        $this->actingAs($this->admin)->postJson('/time-clock/devices/999/revoke')->assertNotFound();
    }
}
