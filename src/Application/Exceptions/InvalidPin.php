<?php

namespace Sd\TimeClock\Application\Exceptions;

use InvalidArgumentException;

final class InvalidPin extends InvalidArgumentException
{
    public function __construct()
    {
        parent::__construct('The PIN does not meet the PIN rules.');
    }
}
