<?php

namespace Sd\TimeClock\Tests\Feature;

use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\Test;
use Sd\TimeClock\Tests\Support\User;
use Sd\TimeClock\Tests\TestCase;

/**
 * The consumer app defines the ability before the package boots.
 */
final class AdminGateDefinedByAppTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        Gate::define('time-clock.admin', fn () => true);
    }

    #[Test]
    public function the_package_does_not_override_an_ability_defined_by_the_app(): void
    {
        $this->assertTrue(Gate::forUser(User::named('Admin'))->allows('time-clock.admin'));
    }
}
