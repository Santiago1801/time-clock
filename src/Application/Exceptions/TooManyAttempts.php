<?php

namespace Sd\TimeClock\Application\Exceptions;

/**
 * The device is rate limited or the employee is locked out.
 */
final class TooManyAttempts extends PunchDenied
{
    public function __construct()
    {
        parent::__construct('Too many attempts. Try again later.');
    }
}
