<?php

namespace Sd\TimeClock\Models\Exceptions;

use LogicException;

final class ImmutablePunchAdjustment extends LogicException
{
    public static function cannotUpdate(): self
    {
        return new self('Punch adjustments are append-only and cannot be updated. Record a new adjustment instead.');
    }

    public static function cannotDelete(): self
    {
        return new self('Punch adjustments are append-only and cannot be deleted. Void the added punch instead.');
    }
}
