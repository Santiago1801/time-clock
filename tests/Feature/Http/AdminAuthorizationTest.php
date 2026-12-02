<?php

namespace Sd\TimeClock\Tests\Feature\Http;

use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Sd\TimeClock\Models\Device;
use Sd\TimeClock\Tests\Support\InteractsWithTimeClock;
use Sd\TimeClock\Tests\Support\User;
use Sd\TimeClock\Tests\TestCase;

final class AdminAuthorizationTest extends TestCase
{
    use InteractsWithTimeClock;

    private User $target;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeClock();
        $this->enrollDevice('Existing');
        $this->target = $this->employee('Ana', 'E-100');
    }

    /**
     * @return iterable<string, array{string, string, array<string, mixed>, int}>
     */
    public static function adminRoutes(): iterable
    {
        yield 'enroll' => ['POST', '/time-clock/devices/enroll', ['name' => 'New'], 201];
        yield 'list' => ['GET', '/time-clock/devices', [], 200];
        yield 'rename' => ['PATCH', '/time-clock/devices/{device}', ['name' => 'Renamed'], 200];
        yield 'revoke' => ['POST', '/time-clock/devices/{device}/revoke', [], 200];
        yield 'set credentials' => ['PUT', '/time-clock/credentials/{user}', ['employee_code' => 'E-200', 'pin' => '4321'], 200];
        yield 'unlock' => ['POST', '/time-clock/credentials/{user}/unlock', [], 200];
        yield 'list credentials' => ['GET', '/time-clock/credentials', [], 200];
        yield 'search employees' => ['GET', '/time-clock/employees?q=Ana', [], 200];
        yield 'report' => ['GET', '/time-clock/report?start=2026-12-01&end=2026-12-02', [], 200];
        yield 'export' => ['GET', '/time-clock/report/export?start=2026-12-01&end=2026-12-02', [], 200];
        yield 'corrections log' => ['GET', '/time-clock/adjustments?start=2026-12-01&end=2026-12-02', [], 200];
    }

    #[Test]
    #[DataProvider('adminRoutes')]
    public function guests_are_rejected(string $method, string $uri, array $body, int $success): void
    {
        $this->json($method, $this->resolve($uri), $body)->assertUnauthorized();
        $this->assertNothingChanged();
    }

    #[Test]
    #[DataProvider('adminRoutes')]
    public function users_without_the_ability_are_forbidden_by_default(string $method, string $uri, array $body, int $success): void
    {
        $this->actingAs(User::named('Cashier'))->json($method, $this->resolve($uri), $body)->assertForbidden();
        $this->assertNothingChanged();
    }

    #[Test]
    #[DataProvider('adminRoutes')]
    public function users_denied_by_the_app_gate_are_forbidden(string $method, string $uri, array $body, int $success): void
    {
        $admin = User::named('Admin');
        Gate::define('time-clock.admin', fn (User $user) => $user->is($admin));

        $this->actingAs(User::named('Cashier'))->json($method, $this->resolve($uri), $body)->assertForbidden();
        $this->assertNothingChanged();
    }

    #[Test]
    #[DataProvider('adminRoutes')]
    public function admins_are_allowed(string $method, string $uri, array $body, int $success): void
    {
        $admin = User::named('Admin');
        Gate::define('time-clock.admin', fn (User $user) => $user->is($admin));

        $this->actingAs($admin)->json($method, $this->resolve($uri), $body)->assertStatus($success);
    }

    #[Test]
    public function the_ability_name_is_configurable(): void
    {
        config()->set('time-clock.admin_ability', 'manage-time-clock');
        $admin = User::named('Admin');
        Gate::define('manage-time-clock', fn (User $user) => $user->is($admin));

        $this->actingAs($admin)->getJson('/time-clock/devices')->assertOk();
    }

    private function resolve(string $uri): string
    {
        return strtr($uri, [
            '{device}' => (string) Device::query()->sole()->id,
            '{user}' => (string) $this->target->id,
        ]);
    }

    private function assertNothingChanged(): void
    {
        $this->assertDatabaseCount('time_clock_devices', 1);
        $this->assertDatabaseHas('time_clock_devices', ['name' => 'Existing', 'revoked_at' => null]);
        $this->assertDatabaseHas('time_clock_credentials', ['employee_code' => 'E-100']);
    }
}
