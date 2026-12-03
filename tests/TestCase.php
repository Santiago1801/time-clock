<?php

namespace Sd\TimeClock\Tests;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Maatwebsite\Excel\ExcelServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;
use Sd\TimeClock\Tests\Support\User;
use Sd\TimeClock\TimeClockServiceProvider;

/**
 * Tests run with the app timezone set to America/Costa_Rica, so the PHP
 * default timezone is not UTC and UTC storage is really exercised.
 *
 * Laravel 11's skeleton reads APP_TIMEZONE (phpunit.xml.dist); Laravel 12's
 * hardcodes 'UTC', so defineEnvironment() also sets it explicitly.
 */
abstract class TestCase extends Orchestra
{
    use RefreshDatabase;

    protected const APP_TIMEZONE = 'America/Costa_Rica';

    protected function getPackageProviders($app): array
    {
        return [ExcelServiceProvider::class, TimeClockServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.timezone', self::APP_TIMEZONE);
        $app['config']->set('time-clock.timezone', self::APP_TIMEZONE);
        date_default_timezone_set(self::APP_TIMEZONE);

        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);

        // Needed by EncryptCookies in the `web` group.
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('k', 32)));

        $app['config']->set('time-clock.user_model', User::class);
        $app['config']->set('auth.providers.users.model', User::class);
    }

    protected function afterRefreshingDatabase(): void
    {
        // Minimal `users` table, standing in for the consumer app's.
        if (! Schema::hasTable('users')) {
            Schema::create('users', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('email')->unique();
                $table->string('password');
                $table->rememberToken();
                $table->timestamps();
            });
        }
    }
}
