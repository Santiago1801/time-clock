<?php

namespace Sd\TimeClock\Tests\Feature\Http;

use PHPUnit\Framework\Attributes\Test;
use Sd\TimeClock\Application\ManageDevices;
use Sd\TimeClock\Models\Credential;
use Sd\TimeClock\Models\Device;
use Sd\TimeClock\Tests\Support\InteractsWithTimeClock;
use Sd\TimeClock\Tests\Support\User;
use Sd\TimeClock\Tests\TestCase;

final class PunchEndpointTest extends TestCase
{
    use InteractsWithTimeClock;

    private string $token;

    private User $ana;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeClock();
        $this->token = $this->enrollDevice();
        $this->ana = $this->employee('Ana', 'E-100', '1234');
    }

    #[Test]
    public function it_records_a_punch_with_server_time_device_and_ip(): void
    {
        $response = $this->punch(['employee_code' => 'E-100', 'pin' => '1234', 'type' => 'in'], $this->token);

        $response->assertCreated()->assertExactJson([
            'employee' => ['name' => 'Ana'],
            'type' => 'in',
            'occurred_at' => '2026-12-02T08:00:00-06:00',
        ]);

        $this->assertDatabaseHas('punch_events', [
            'user_id' => $this->ana->id,
            'type' => 'in',
            'occurred_at' => '2026-12-02 14:00:00',
            'device_id' => $this->deviceId(),
            'ip' => '127.0.0.1',
        ]);
    }

    #[Test]
    public function it_ignores_client_sent_times_and_identity_fields(): void
    {
        $other = User::named('Other');

        $this->punch([
            'employee_code' => 'E-100',
            'pin' => '1234',
            'type' => 'in',
            'occurred_at' => '2020-01-01 00:00:00',
            'date' => '2020-01-01',
            'time' => '00:00',
            'user_id' => $other->id,
            'device_id' => 999,
            'ip' => '198.51.100.7',
            'status' => 'needs_review',
        ], $this->token)->assertCreated()->assertJsonPath('occurred_at', '2026-12-02T08:00:00-06:00');

        $this->assertDatabaseCount('punch_events', 1);
        $this->assertDatabaseHas('punch_events', [
            'user_id' => $this->ana->id,
            'occurred_at' => '2026-12-02 14:00:00',
            'device_id' => $this->deviceId(),
            'ip' => '127.0.0.1',
            'status' => 'ok',
        ]);
    }

    #[Test]
    public function it_records_the_employee_from_the_code_even_when_another_user_is_logged_in(): void
    {
        $cashier = User::named('Cashier');

        $this->actingAs($cashier)
            ->punch(['employee_code' => 'E-100', 'pin' => '1234', 'type' => 'in'], $this->token)
            ->assertCreated()
            ->assertJsonPath('employee.name', 'Ana');

        $this->assertDatabaseHas('punch_events', ['user_id' => $this->ana->id]);
        $this->assertDatabaseMissing('punch_events', ['user_id' => $cashier->id]);
    }

    #[Test]
    public function it_updates_the_device_last_used_at_on_success(): void
    {
        $this->assertNull(Device::query()->sole()->last_used_at);

        $this->punch(['employee_code' => 'E-100', 'pin' => '1234', 'type' => 'in'], $this->token)->assertCreated();

        $this->assertTrue(Device::query()->sole()->last_used_at->equalTo($this->clock->now()));
    }

    #[Test]
    public function it_does_not_update_last_used_at_on_failure(): void
    {
        $this->punch(['employee_code' => 'E-100', 'pin' => '9999', 'type' => 'in'], $this->token)->assertStatus(422);

        $this->assertNull(Device::query()->sole()->last_used_at);
    }

    #[Test]
    public function it_rejects_a_request_without_device_cookie(): void
    {
        $this->punch(['employee_code' => 'E-100', 'pin' => '1234', 'type' => 'in'], null)
            ->assertForbidden()
            ->assertJsonPath('code', 'device_not_enrolled');

        $this->assertDatabaseCount('punch_events', 0);
    }

    #[Test]
    public function it_rejects_an_unknown_device_token(): void
    {
        $this->punch(['employee_code' => 'E-100', 'pin' => '1234', 'type' => 'in'], str_repeat('a', 80))
            ->assertForbidden()
            ->assertJsonPath('code', 'device_not_enrolled');

        $this->assertDatabaseCount('punch_events', 0);
    }

    #[Test]
    public function it_rejects_a_revoked_device(): void
    {
        $this->app->make(ManageDevices::class)->revoke($this->deviceId());

        $this->punch(['employee_code' => 'E-100', 'pin' => '1234', 'type' => 'in'], $this->token)
            ->assertForbidden()
            ->assertJsonPath('code', 'device_not_enrolled');

        $this->assertDatabaseCount('punch_events', 0);
    }

    #[Test]
    public function the_device_check_runs_before_input_validation(): void
    {
        $this->punch([], null)->assertForbidden()->assertJsonPath('code', 'device_not_enrolled');
    }

    #[Test]
    public function it_validates_the_input(): void
    {
        $this->punch(['employee_code' => '', 'type' => 'sideways'], $this->token)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['employee_code', 'pin', 'type']);
    }

    #[Test]
    public function a_wrong_pin_is_rejected_and_counted(): void
    {
        $this->punch(['employee_code' => 'E-100', 'pin' => '9999', 'type' => 'in'], $this->token)
            ->assertStatus(422)
            ->assertExactJson(['message' => 'Invalid employee code or PIN.', 'code' => 'invalid_credentials']);

        $this->assertSame(1, $this->credential()->failed_attempts);
        $this->assertDatabaseCount('punch_events', 0);
    }

    #[Test]
    public function an_unknown_employee_code_looks_exactly_like_a_wrong_pin(): void
    {
        $wrongPin = $this->punch(['employee_code' => 'E-100', 'pin' => '9999', 'type' => 'in'], $this->token);
        $unknown = $this->punch(['employee_code' => 'E-404', 'pin' => '9999', 'type' => 'in'], $this->token);

        $this->assertSame($wrongPin->getStatusCode(), $unknown->getStatusCode());
        $this->assertSame($wrongPin->getContent(), $unknown->getContent());
    }

    #[Test]
    public function a_correct_pin_resets_the_failed_attempts(): void
    {
        $this->punch(['employee_code' => 'E-100', 'pin' => '9999', 'type' => 'in'], $this->token);
        $this->punch(['employee_code' => 'E-100', 'pin' => '1234', 'type' => 'in'], $this->token)->assertCreated();

        $this->assertSame(0, $this->credential()->failed_attempts);
    }

    #[Test]
    public function the_employee_is_locked_after_too_many_failures_until_the_lock_expires(): void
    {
        config()->set('time-clock.max_failed_attempts', 3);
        config()->set('time-clock.lockout_minutes', 15);

        foreach (range(1, 3) as $attempt) {
            $this->punch(['employee_code' => 'E-100', 'pin' => '9999', 'type' => 'in'], $this->token)->assertStatus(422);
        }

        $this->assertTrue($this->credential()->locked_until->equalTo($this->clock->now()->addMinutes(15)));

        // Even the right PIN is refused while locked.
        $this->punch(['employee_code' => 'E-100', 'pin' => '1234', 'type' => 'in'], $this->token)
            ->assertStatus(429)
            ->assertExactJson(['message' => 'Too many attempts. Try again later.', 'code' => 'too_many_attempts']);

        $this->clock->travelTo($this->clock->now()->addMinutes(14));
        $this->punch(['employee_code' => 'E-100', 'pin' => '1234', 'type' => 'in'], $this->token)->assertStatus(429);

        $this->clock->travelTo($this->clock->now()->addMinutes(1));
        $this->punch(['employee_code' => 'E-100', 'pin' => '1234', 'type' => 'in'], $this->token)->assertCreated();

        $this->assertSame(0, $this->credential()->failed_attempts);
        $this->assertNull($this->credential()->locked_until);
        $this->assertDatabaseCount('punch_events', 1);
    }

    #[Test]
    public function the_lockout_is_per_employee(): void
    {
        config()->set('time-clock.max_failed_attempts', 2);
        $this->employee('Luis', 'E-200', '5678');

        $this->punch(['employee_code' => 'E-100', 'pin' => '9999', 'type' => 'in'], $this->token);
        $this->punch(['employee_code' => 'E-100', 'pin' => '9999', 'type' => 'in'], $this->token);

        $this->punch(['employee_code' => 'E-200', 'pin' => '5678', 'type' => 'in'], $this->token)->assertCreated();
    }

    #[Test]
    public function the_device_is_rate_limited_after_too_many_failures(): void
    {
        config()->set('time-clock.device_max_attempts_per_minute', 3);

        foreach (['E-401', 'E-402', 'E-403'] as $code) {
            $this->punch(['employee_code' => $code, 'pin' => '0000', 'type' => 'in'], $this->token)->assertStatus(422);
        }

        // Even valid credentials are refused from this device for now.
        $this->punch(['employee_code' => 'E-100', 'pin' => '1234', 'type' => 'in'], $this->token)
            ->assertStatus(429)
            ->assertExactJson(['message' => 'Too many attempts. Try again later.', 'code' => 'too_many_attempts']);

        // Other devices are not affected.
        $this->punch(['employee_code' => 'E-100', 'pin' => '1234', 'type' => 'in'], $this->enrollDevice('Back office'))
            ->assertCreated();
    }

    #[Test]
    public function a_double_clock_in_is_rejected_with_a_code(): void
    {
        $this->punch(['employee_code' => 'E-100', 'pin' => '1234', 'type' => 'in'], $this->token)->assertCreated();

        $this->punch(['employee_code' => 'E-100', 'pin' => '1234', 'type' => 'in'], $this->token)
            ->assertStatus(422)
            ->assertJsonPath('code', 'already_clocked_in');

        $this->assertDatabaseCount('punch_events', 1);
    }

    #[Test]
    public function clocking_out_without_clocking_in_is_rejected_with_a_code(): void
    {
        $this->punch(['employee_code' => 'E-100', 'pin' => '1234', 'type' => 'out'], $this->token)
            ->assertStatus(422)
            ->assertJsonPath('code', 'not_clocked_in');

        $this->assertDatabaseCount('punch_events', 0);
    }

    #[Test]
    public function a_full_shift_can_be_recorded(): void
    {
        $this->punch(['employee_code' => 'E-100', 'pin' => '1234', 'type' => 'in'], $this->token)->assertCreated();
        $this->clock->travelTo($this->clock->now()->addHours(8));

        $this->punch(['employee_code' => 'E-100', 'pin' => '1234', 'type' => 'out'], $this->token)
            ->assertCreated()
            ->assertJsonPath('type', 'out')
            ->assertJsonPath('occurred_at', '2026-12-02T16:00:00-06:00');
    }

    private function deviceId(): int
    {
        return Device::query()->sole()->id;
    }

    private function credential(): Credential
    {
        return Credential::query()->where('user_id', $this->ana->id)->sole();
    }
}
