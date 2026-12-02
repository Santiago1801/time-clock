<?php

namespace Sd\TimeClock\Tests\Feature\Http;

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Sd\TimeClock\Models\Credential;
use Sd\TimeClock\Tests\Support\InteractsWithTimeClock;
use Sd\TimeClock\Tests\Support\User;
use Sd\TimeClock\Tests\TestCase;

final class CredentialAdminTest extends TestCase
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
    public function it_sets_the_employee_code_and_a_hashed_pin(): void
    {
        $ana = User::named('Ana');

        $this->actingAs($this->admin)
            ->putJson("/time-clock/credentials/{$ana->id}", ['employee_code' => 'E-100', 'pin' => '0420', 'pin_hash' => 'x'])
            ->assertOk()
            ->assertExactJson(['credential' => ['user_id' => $ana->id, 'employee_code' => 'E-100']]);

        $credential = Credential::query()->sole();
        $this->assertSame($ana->id, $credential->user_id);
        $this->assertSame('E-100', $credential->employee_code);
        $this->assertNotSame('0420', $credential->pin_hash);
        $this->assertTrue(Hash::check('0420', $credential->pin_hash));
    }

    #[Test]
    public function resetting_the_pin_clears_failed_attempts_and_lock(): void
    {
        $ana = $this->employee('Ana', 'E-100', '1234');
        Credential::query()->update(['failed_attempts' => 5, 'locked_until' => '2026-12-02 15:00:00']);

        $this->actingAs($this->admin)
            ->putJson("/time-clock/credentials/{$ana->id}", ['employee_code' => 'E-101', 'pin' => '5678'])
            ->assertOk();

        $credential = Credential::query()->sole();
        $this->assertSame('E-101', $credential->employee_code);
        $this->assertSame(0, $credential->failed_attempts);
        $this->assertNull($credential->locked_until);
        $this->assertTrue(Hash::check('5678', $credential->pin_hash));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidPins(): iterable
    {
        yield 'too short' => ['123'];
        yield 'too long' => ['123456789'];
        yield 'letters' => ['12ab'];
        yield 'empty' => [''];
    }

    #[Test]
    #[DataProvider('invalidPins')]
    public function it_rejects_invalid_pins(string $pin): void
    {
        $ana = User::named('Ana');

        $this->actingAs($this->admin)
            ->putJson("/time-clock/credentials/{$ana->id}", ['employee_code' => 'E-100', 'pin' => $pin])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['pin']);

        $this->assertDatabaseCount('time_clock_credentials', 0);
    }

    #[Test]
    public function the_pin_length_is_configurable(): void
    {
        config()->set('time-clock.pin_min_length', 6);
        $ana = User::named('Ana');

        $this->actingAs($this->admin)
            ->putJson("/time-clock/credentials/{$ana->id}", ['employee_code' => 'E-100', 'pin' => '1234'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['pin']);

        $this->actingAs($this->admin)
            ->putJson("/time-clock/credentials/{$ana->id}", ['employee_code' => 'E-100', 'pin' => '123456'])
            ->assertOk();
    }

    #[Test]
    public function employee_codes_are_unique_across_users(): void
    {
        $this->employee('Ana', 'E-100');
        $luis = User::named('Luis');

        $this->actingAs($this->admin)
            ->putJson("/time-clock/credentials/{$luis->id}", ['employee_code' => 'E-100', 'pin' => '1234'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['employee_code']);
    }

    #[Test]
    public function an_employee_can_keep_their_own_code(): void
    {
        $ana = $this->employee('Ana', 'E-100');

        $this->actingAs($this->admin)
            ->putJson("/time-clock/credentials/{$ana->id}", ['employee_code' => 'E-100', 'pin' => '9876'])
            ->assertOk();

        $this->assertDatabaseCount('time_clock_credentials', 1);
    }

    #[Test]
    public function it_returns_404_for_an_unknown_user(): void
    {
        $this->actingAs($this->admin)
            ->putJson('/time-clock/credentials/999', ['employee_code' => 'E-100', 'pin' => '1234'])
            ->assertNotFound();

        $this->assertDatabaseCount('time_clock_credentials', 0);
    }

    #[Test]
    public function it_unlocks_an_employee(): void
    {
        $ana = $this->employee('Ana', 'E-100', '1234');
        Credential::query()->update(['failed_attempts' => 5, 'locked_until' => '2026-12-02 15:00:00']);

        $this->actingAs($this->admin)->postJson("/time-clock/credentials/{$ana->id}/unlock")->assertOk();

        $credential = Credential::query()->sole();
        $this->assertSame(0, $credential->failed_attempts);
        $this->assertNull($credential->locked_until);
        $this->assertTrue(Hash::check('1234', $credential->pin_hash), 'Unlock keeps the PIN.');

        $this->punch(['employee_code' => 'E-100', 'pin' => '1234', 'type' => 'in'], $this->enrollDevice())->assertCreated();
    }

    #[Test]
    public function unlocking_an_employee_without_credentials_returns_404(): void
    {
        $ana = User::named('Ana');

        $this->actingAs($this->admin)->postJson("/time-clock/credentials/{$ana->id}/unlock")->assertNotFound();
    }
}
