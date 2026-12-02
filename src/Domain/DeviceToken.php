<?php

namespace Sd\TimeClock\Domain;

/**
 * Secret that identifies an enrolled device. Only its hash is stored.
 */
final class DeviceToken
{
    private const BYTES = 40;

    public static function generate(): string
    {
        return bin2hex(random_bytes(self::BYTES));
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}
