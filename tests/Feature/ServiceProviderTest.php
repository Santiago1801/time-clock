<?php

namespace Sd\TimeClock\Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use PHPUnit\Framework\Attributes\Test;
use Sd\TimeClock\Domain\Clock;
use Sd\TimeClock\Domain\Punch;
use Sd\TimeClock\Domain\PunchEventRepository;
use Sd\TimeClock\Domain\PunchType;
use Sd\TimeClock\Domain\ShiftCalculator;
use Sd\TimeClock\Infrastructure\EloquentPunchEventRepository;
use Sd\TimeClock\Infrastructure\SystemClock;
use Sd\TimeClock\Tests\Support\User;
use Sd\TimeClock\Tests\TestCase;
use Sd\TimeClock\TimeClockServiceProvider;

final class ServiceProviderTest extends TestCase
{
    #[Test]
    public function it_merges_the_default_config(): void
    {
        // The test case points `user_model` at a test model; check the shipped default.
        $this->assertSame('App\\User', (require __DIR__.'/../../config/time-clock.php')['user_model']);
        $this->assertNotNull(config('time-clock.user_model'));
        $this->assertSame(16, config('time-clock.open_shift_review_hours'));
        $this->assertSame(self::APP_TIMEZONE, config('time-clock.timezone'));
    }

    #[Test]
    public function it_merges_the_stage_two_config_defaults(): void
    {
        $this->assertSame('time-clock', config('time-clock.route_prefix'));
        $this->assertSame(['web'], config('time-clock.middleware'));
        $this->assertSame('time-clock.admin', config('time-clock.admin_ability'));
        $this->assertSame('time_clock_device', config('time-clock.device_cookie'));
        $this->assertSame(60 * 24 * 365 * 5, config('time-clock.device_cookie_minutes'));
        $this->assertSame(4, config('time-clock.pin_min_length'));
        $this->assertSame(8, config('time-clock.pin_max_length'));
        $this->assertSame(5, config('time-clock.max_failed_attempts'));
        $this->assertSame(15, config('time-clock.lockout_minutes'));
        $this->assertSame(10, config('time-clock.device_max_attempts_per_minute'));
    }

    #[Test]
    public function it_denies_the_admin_ability_unless_the_app_defines_it(): void
    {
        $this->assertTrue(Gate::has('time-clock.admin'));
        $this->assertFalse(Gate::forUser(User::named('Anyone'))->allows('time-clock.admin'));
    }

    #[Test]
    public function it_registers_the_routes_with_the_configured_prefix_and_middleware(): void
    {
        $routes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => str_starts_with($route->uri(), 'time-clock/'))
            ->mapWithKeys(fn ($route) => [implode('|', $route->methods()).' '.$route->uri() => $route->gatherMiddleware()]);

        $this->assertEqualsCanonicalizing([
            'POST time-clock/punch',
            'POST time-clock/devices/enroll',
            'GET|HEAD time-clock/devices',
            'PATCH time-clock/devices/{device}',
            'POST time-clock/devices/{device}/revoke',
            'PUT time-clock/credentials/{user}',
            'POST time-clock/credentials/{user}/unlock',
            'GET|HEAD time-clock/device',
            'GET|HEAD time-clock/csrf-token',
            'GET|HEAD time-clock/credentials',
            'GET|HEAD time-clock/employees',
            'GET|HEAD time-clock/report',
            'GET|HEAD time-clock/report/export',
            'POST time-clock/adjustments',
            'GET|HEAD time-clock/adjustments',
        ], $routes->keys()->all());

        foreach ($routes as $uri => $middleware) {
            $this->assertContains('web', $middleware, $uri);
        }

        $this->assertNotContains('auth', $routes['POST time-clock/punch'], 'Punching must not depend on the session user.');
        $this->assertContains('auth', $routes['GET|HEAD time-clock/devices']);
        $this->assertNotContains('auth', $routes['GET|HEAD time-clock/device'], 'The kiosk checks enrollment without a login.');
        $this->assertNotContains('auth', $routes['GET|HEAD time-clock/csrf-token'], 'The kiosk refreshes its CSRF token without a login.');
        $this->assertContains('auth', $routes['GET|HEAD time-clock/report/export']);
        $this->assertContains('auth', $routes['POST time-clock/adjustments']);
        $this->assertContains('auth', $routes['GET|HEAD time-clock/adjustments']);
    }

    #[Test]
    public function it_merges_the_stage_four_config_defaults(): void
    {
        $this->assertSame(62, config('time-clock.adjustment_max_age_days'));
        $this->assertSame(5, config('time-clock.adjustment_reason_min_length'));
        $this->assertFalse(config('time-clock.allow_self_adjustment'));
    }

    #[Test]
    public function it_merges_the_stage_three_config_defaults(): void
    {
        $this->assertSame(93, config('time-clock.report_max_days'));
    }

    #[Test]
    public function it_publishes_the_vue_components_translations_and_config(): void
    {
        $assets = ServiceProvider::pathsToPublish(TimeClockServiceProvider::class, 'time-clock-assets');
        $this->assertCount(1, $assets);
        $this->assertSame(realpath(__DIR__.'/../../resources/js'), realpath((string) array_key_first($assets)));
        $this->assertSame(resource_path('assets/js/vendor/time-clock'), array_values($assets)[0]);

        foreach (['TimeClockPunchModal.vue', 'TimeClockReport.vue', 'TimeClockAdmin.vue'] as $component) {
            $this->assertFileExists(__DIR__.'/../../resources/js/components/'.$component);
        }
        $this->assertFileExists(__DIR__.'/../../resources/js/messages/es.js');

        $lang = ServiceProvider::pathsToPublish(TimeClockServiceProvider::class, 'time-clock-lang');
        $this->assertSame([lang_path('vendor/time-clock')], array_values($lang));
    }

    #[Test]
    public function it_binds_the_ports(): void
    {
        $this->assertInstanceOf(SystemClock::class, $this->app->make(Clock::class));
        $this->assertInstanceOf(EloquentPunchEventRepository::class, $this->app->make(PunchEventRepository::class));
    }

    #[Test]
    public function it_builds_the_shift_calculator_from_config(): void
    {
        config()->set('time-clock.open_shift_review_hours', 1);

        $calculator = $this->app->make(ShiftCalculator::class);
        $now = CarbonImmutable::parse('2026-12-02 14:00:00', 'UTC');
        $shifts = $calculator->calculate([
            new Punch(PunchType::In, $now->subMinutes(61)),
        ], $now);

        $this->assertTrue($shifts[0]->needsReview);
    }

    #[Test]
    public function it_loads_the_migrations(): void
    {
        $this->assertTrue(Schema::hasTable('punch_events'));
        $this->assertTrue(Schema::hasColumns('punch_events', [
            'id', 'user_id', 'type', 'occurred_at', 'device_id', 'ip', 'status', 'created_at', 'updated_at',
        ]));
        $this->assertTrue(Schema::hasColumns('time_clock_devices', [
            'id', 'name', 'token_hash', 'last_used_at', 'revoked_at', 'enrolled_by', 'created_at', 'updated_at',
        ]));
        $this->assertTrue(Schema::hasColumns('time_clock_credentials', [
            'id', 'user_id', 'employee_code', 'pin_hash', 'failed_attempts', 'locked_until', 'created_at', 'updated_at',
        ]));
    }

    #[Test]
    public function the_system_clock_returns_the_current_time_in_utc(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-02 08:00:00', self::APP_TIMEZONE));

        try {
            $now = (new SystemClock())->now();
        } finally {
            CarbonImmutable::setTestNow();
        }

        $this->assertSame('UTC', $now->getTimezone()->getName());
        $this->assertSame('2026-12-02 14:00:00', $now->format('Y-m-d H:i:s'));
    }
}
