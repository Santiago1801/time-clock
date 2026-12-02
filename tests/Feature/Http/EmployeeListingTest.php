<?php

namespace Sd\TimeClock\Tests\Feature\Http;

use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\Test;
use Sd\TimeClock\Models\Credential;
use Sd\TimeClock\Tests\Support\InteractsWithTimeClock;
use Sd\TimeClock\Tests\Support\User;
use Sd\TimeClock\Tests\TestCase;

/**
 * Admin listings used by the admin UI: credentials and employee search.
 */
final class EmployeeListingTest extends TestCase
{
    use InteractsWithTimeClock;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeClock(); // 2026-12-02 08:00 Costa Rica
        $this->admin = User::named('Admin');
        Gate::define('time-clock.admin', fn (User $user) => $user->is($this->admin));
    }

    #[Test]
    public function it_lists_credentials_with_names_and_lock_state_but_never_the_pin_hash(): void
    {
        $luis = $this->employee('Luis', 'E-200');
        $ana = $this->employee('Ana', 'E-100');
        Credential::query()->where('user_id', $luis->id)
            ->update(['failed_attempts' => 5, 'locked_until' => '2026-12-02 14:15:00']);

        $response = $this->actingAs($this->admin)->getJson('/time-clock/credentials');

        $response->assertOk()->assertExactJson(['credentials' => [
            [
                'user_id' => $ana->id,
                'name' => 'Ana',
                'employee_code' => 'E-100',
                'failed_attempts' => 0,
                'locked' => false,
                'locked_until' => null,
            ],
            [
                'user_id' => $luis->id,
                'name' => 'Luis',
                'employee_code' => 'E-200',
                'failed_attempts' => 5,
                'locked' => true,
                'locked_until' => '2026-12-02T08:15:00-06:00',
            ],
        ]]);

        $this->assertStringNotContainsString('pin', $response->getContent());
        $this->assertStringNotContainsString('$2y$', $response->getContent());
    }

    #[Test]
    public function an_expired_lock_is_reported_as_unlocked(): void
    {
        $ana = $this->employee('Ana', 'E-100');
        Credential::query()->where('user_id', $ana->id)
            ->update(['failed_attempts' => 5, 'locked_until' => '2026-12-02 13:00:00']);

        $this->actingAs($this->admin)
            ->getJson('/time-clock/credentials')
            ->assertOk()
            ->assertJsonPath('credentials.0.locked', false)
            ->assertJsonPath('credentials.0.locked_until', '2026-12-02T07:00:00-06:00');
    }

    #[Test]
    public function a_credential_whose_user_was_deleted_has_a_null_name(): void
    {
        $ana = $this->employee('Ana', 'E-100');
        $ana->delete();

        $this->actingAs($this->admin)
            ->getJson('/time-clock/credentials')
            ->assertOk()
            ->assertJsonPath('credentials.0.name', null)
            ->assertJsonPath('credentials.0.employee_code', 'E-100');
    }

    #[Test]
    public function it_searches_employees_by_name_with_their_code(): void
    {
        $ana = $this->employee('Ana Mora', 'E-100');
        $mariana = User::named('Mariana Solis');
        User::named('Luis');

        $this->actingAs($this->admin)
            ->getJson('/time-clock/employees?q=ana')
            ->assertOk()
            ->assertExactJson(['employees' => [
                ['id' => $ana->id, 'name' => 'Ana Mora', 'employee_code' => 'E-100'],
                ['id' => $mariana->id, 'name' => 'Mariana Solis', 'employee_code' => null],
            ]]);
    }

    #[Test]
    public function the_employee_search_returns_at_most_twenty(): void
    {
        foreach (range(1, 25) as $i) {
            User::named(sprintf('Worker %02d', $i));
        }

        $this->actingAs($this->admin)
            ->getJson('/time-clock/employees?q=Worker')
            ->assertOk()
            ->assertJsonCount(20, 'employees')
            ->assertJsonPath('employees.0.name', 'Worker 01');
    }

    #[Test]
    public function the_employee_search_treats_like_wildcards_literally(): void
    {
        User::named('Ana');
        $percent = User::named('100% Luis');

        $this->actingAs($this->admin)
            ->getJson('/time-clock/employees?q='.urlencode('%'))
            ->assertOk()
            ->assertJsonCount(1, 'employees')
            ->assertJsonPath('employees.0.id', $percent->id);
    }

    #[Test]
    public function an_empty_search_lists_employees_alphabetically(): void
    {
        User::named('Luis');
        User::named('Ana');

        $this->actingAs($this->admin)
            ->getJson('/time-clock/employees')
            ->assertOk()
            ->assertJsonPath('employees.0.name', 'Admin')
            ->assertJsonPath('employees.1.name', 'Ana')
            ->assertJsonPath('employees.2.name', 'Luis')
            ->assertJsonCount(3, 'employees');
    }

    #[Test]
    public function the_search_term_is_validated(): void
    {
        $this->actingAs($this->admin)
            ->getJson('/time-clock/employees?q='.str_repeat('a', 101))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['q']);
    }
}
