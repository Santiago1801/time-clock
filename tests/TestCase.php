<?php

namespace Sd\TimeClock\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Orchestra\Testbench\TestCase as Orchestra;
use Sd\TimeClock\TimeClockServiceProvider;

/**
 * The app timezone comes from APP_TIMEZONE in phpunit.xml.dist
 * (America/Costa_Rica), so the PHP default timezone is not UTC in tests.
 */
abstract class TestCase extends Orchestra
{
    use RefreshDatabase;

    protected const APP_TIMEZONE = 'America/Costa_Rica';

    protected function getPackageProviders($app): array
    {
        return [TimeClockServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);
    }
}
