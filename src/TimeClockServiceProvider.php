<?php

namespace Sd\TimeClock;

use Illuminate\Cache\RateLimiter;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Sd\TimeClock\Domain\Clock;
use Sd\TimeClock\Domain\CredentialRepository;
use Sd\TimeClock\Domain\DeviceAttemptLimiter;
use Sd\TimeClock\Domain\DeviceRepository;
use Sd\TimeClock\Application\CorrectPunches;
use Sd\TimeClock\Application\ShiftReport;
use Sd\TimeClock\Domain\EmployeeDirectory;
use Sd\TimeClock\Domain\EmployeeLock;
use Sd\TimeClock\Domain\LockoutPolicy;
use Sd\TimeClock\Domain\PinHasher;
use Sd\TimeClock\Domain\PinPolicy;
use Sd\TimeClock\Domain\PunchAdjustmentRepository;
use Sd\TimeClock\Domain\PunchEventRepository;
use Sd\TimeClock\Domain\ShiftCalculator;
use Sd\TimeClock\Infrastructure\DatabaseEmployeeLock;
use Sd\TimeClock\Infrastructure\EloquentCredentialRepository;
use Sd\TimeClock\Infrastructure\EloquentDeviceRepository;
use Sd\TimeClock\Infrastructure\EloquentEmployeeDirectory;
use Sd\TimeClock\Infrastructure\EloquentPunchAdjustmentRepository;
use Sd\TimeClock\Infrastructure\EloquentPunchEventRepository;
use Sd\TimeClock\Infrastructure\LaravelPinHasher;
use Sd\TimeClock\Infrastructure\RateLimiterDeviceAttemptLimiter;
use Sd\TimeClock\Infrastructure\SystemClock;

class TimeClockServiceProvider extends ServiceProvider
{
    private const CONFIG = __DIR__.'/../config/time-clock.php';

    private const MIGRATIONS = __DIR__.'/../database/migrations';

    private const ROUTES = __DIR__.'/../routes/web.php';

    private const LANG = __DIR__.'/../lang';

    private const ASSETS = __DIR__.'/../resources/js';

    public function register(): void
    {
        $this->mergeConfigFrom(self::CONFIG, 'time-clock');

        $this->app->singleton(Clock::class, SystemClock::class);
        $this->app->bind(PunchEventRepository::class, EloquentPunchEventRepository::class);
        $this->app->bind(PunchAdjustmentRepository::class, EloquentPunchAdjustmentRepository::class);
        $this->app->bind(DeviceRepository::class, EloquentDeviceRepository::class);
        $this->app->bind(CredentialRepository::class, EloquentCredentialRepository::class);
        $this->app->bind(EmployeeLock::class, DatabaseEmployeeLock::class);
        $this->app->bind(PinHasher::class, LaravelPinHasher::class);
        $this->app->bind(EmployeeDirectory::class, EloquentEmployeeDirectory::class);

        // Config-driven services are rebuilt on every resolve so runtime
        // config changes apply.
        $this->app->bind(ShiftCalculator::class, fn ($app) => new ShiftCalculator(
            (int) $app['config']->get('time-clock.open_shift_review_hours', 16),
        ));
        $this->app->bind(ShiftReport::class, fn ($app) => new ShiftReport(
            $app->make(PunchEventRepository::class),
            $app->make(ShiftCalculator::class),
            $app->make(Clock::class),
            $app->make(EmployeeDirectory::class),
            $app->make(CredentialRepository::class),
            $app->make(PunchAdjustmentRepository::class),
            (string) $app['config']->get('time-clock.timezone', 'UTC'),
        ));
        $this->app->bind(CorrectPunches::class, fn ($app) => new CorrectPunches(
            $app->make(PunchEventRepository::class),
            $app->make(PunchAdjustmentRepository::class),
            $app->make(EmployeeLock::class),
            $app->make(Clock::class),
            (int) $app['config']->get('time-clock.adjustment_max_age_days', 62),
            (int) $app['config']->get('time-clock.adjustment_reason_min_length', 5),
            (bool) $app['config']->get('time-clock.allow_self_adjustment', false),
        ));
        $this->app->bind(PinPolicy::class, fn ($app) => new PinPolicy(
            (int) $app['config']->get('time-clock.pin_min_length', 4),
            (int) $app['config']->get('time-clock.pin_max_length', 8),
        ));
        $this->app->bind(LockoutPolicy::class, fn ($app) => new LockoutPolicy(
            (int) $app['config']->get('time-clock.max_failed_attempts', 5),
            (int) $app['config']->get('time-clock.lockout_minutes', 15),
        ));
        $this->app->bind(DeviceAttemptLimiter::class, fn ($app) => new RateLimiterDeviceAttemptLimiter(
            $app->make(RateLimiter::class),
            (int) $app['config']->get('time-clock.device_max_attempts_per_minute', 10),
        ));
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(self::MIGRATIONS);
        $this->loadTranslationsFrom(self::LANG, 'time-clock');
        $this->registerRoutes();

        // After every provider booted, so an ability defined by the app wins.
        $this->app->booted(function () {
            $gate = $this->app->make(Gate::class);
            $ability = (string) config('time-clock.admin_ability');

            if (! $gate->has($ability)) {
                $gate->define($ability, fn () => false);
            }
        });

        if ($this->app->runningInConsole()) {
            $this->publishes([self::CONFIG => config_path('time-clock.php')], 'time-clock-config');
            $this->publishesMigrations([self::MIGRATIONS => database_path('migrations')], 'time-clock-migrations');
            $this->publishes([self::LANG => lang_path('vendor/time-clock')], 'time-clock-lang');
            // Vue 2 components and UI messages; no build step in the package.
            $this->publishes([self::ASSETS => resource_path('assets/js/vendor/time-clock')], 'time-clock-assets');
        }
    }

    private function registerRoutes(): void
    {
        if ($this->app->routesAreCached()) {
            return;
        }

        Route::prefix((string) config('time-clock.route_prefix', 'time-clock'))
            ->middleware((array) config('time-clock.middleware', ['web']))
            ->name('time-clock.')
            ->group(self::ROUTES);
    }
}
