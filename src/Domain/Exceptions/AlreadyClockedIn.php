<?php

namespace Sd\TimeClock\Domain\Exceptions;

final class AlreadyClockedIn extends PunchRejected
{
    public function __construct()
    {
        parent::__construct('The employee is already clocked in.');
    }
}
