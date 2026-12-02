<?php

namespace Sd\TimeClock\Domain\Exceptions;

final class NotClockedIn extends PunchRejected
{
    public function __construct()
    {
        parent::__construct('The employee is not clocked in.');
    }
}
