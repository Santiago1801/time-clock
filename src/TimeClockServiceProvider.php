<?php

namespace Sd\TimeClock;

use Illuminate\Support\ServiceProvider;
use Sd\TimeClock\Domain\Clock;
use Sd\TimeClock\Domain\PunchEventRepository;
use Sd\TimeClock\Domain\ShiftCalculator;
use Sd\TimeClock\Infrastructure\EloquentPunchEventRepository;
use Sd\TimeClock\Infrastructure\SystemClock;

class TimeClockServiceProvider extends ServiceProvider
{
    private const CONFIG = __DIR__.'/../config/time-clock.php';

    private const MIGRATIONS = __DIR__.'/../database/migrations';

    public function register(): void
    {
        $this->mergeConfigFrom(self::CONFIG, 'time-clock');

        $this->app->singleton(Clock::class, SystemClock::class);
        $this->app->bind(PunchEventRepository::class, EloquentPunchEventRepository::class);
        $this->app->bind(ShiftCalculator::class, fn ($app) => new ShiftCalculator(
            (int) $app['config']->get('time-clock.open_shift_review_hours', 16),
        ));
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(self::MIGRATIONS);

        if ($this->app->runningInConsole()) {
            $this->publishes([self::CONFIG => config_path('time-clock.php')], 'time-clock-config');
            $this->publishesMigrations([self::MIGRATIONS => database_path('migrations')], 'time-clock-migrations');
        }
    }
}
