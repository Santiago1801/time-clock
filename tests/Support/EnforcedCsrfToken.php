<?php

namespace Sd\TimeClock\Tests\Support;

use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;

/**
 * Laravel skips the CSRF check while running unit tests from the console.
 * Binding this in place of the framework middleware makes the check run for
 * real, so tests can prove which tokens are accepted.
 */
final class EnforcedCsrfToken extends ValidateCsrfToken
{
    protected function runningUnitTests()
    {
        return false;
    }
}
