<?php

namespace Sd\TimeClock\Application\Exceptions;

final class DeviceNotEnrolled extends PunchDenied
{
    public function __construct()
    {
        parent::__construct('This device is not enrolled for the time clock.');
    }
}
