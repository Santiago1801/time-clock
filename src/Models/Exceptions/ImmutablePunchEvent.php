<?php

namespace Sd\TimeClock\Models\Exceptions;

use LogicException;

final class ImmutablePunchEvent extends LogicException
{
    public static function cannotUpdate(): self
    {
        return new self('Punch events are append-only and cannot be updated. Record an adjustment instead.');
    }

    public static function cannotDelete(): self
    {
        return new self('Punch events are append-only and cannot be deleted. Record an adjustment instead.');
    }
}
