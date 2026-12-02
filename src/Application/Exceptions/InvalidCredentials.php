<?php

namespace Sd\TimeClock\Application\Exceptions;

/**
 * Wrong PIN or unknown employee code. Both look the same on purpose.
 */
final class InvalidCredentials extends PunchDenied
{
    public function __construct()
    {
        parent::__construct('Invalid employee code or PIN.');
    }
}
