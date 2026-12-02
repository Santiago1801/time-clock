<?php

namespace Sd\TimeClock\Http;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * The long-lived cookie that carries a device token. Encryption is done by
 * the `web` group's EncryptCookies middleware.
 */
final class DeviceCookie
{
    public static function name(): string
    {
        return (string) config('time-clock.device_cookie', 'time_clock_device');
    }

    public static function token(Request $request): ?string
    {
        $value = $request->cookie(self::name());

        return is_string($value) && $value !== '' ? $value : null;
    }

    public static function make(string $token): Cookie
    {
        return cookie(
            name: self::name(),
            value: $token,
            minutes: (int) config('time-clock.device_cookie_minutes', 60 * 24 * 365 * 5),
            path: null,
            domain: null,
            secure: null, // follows session.secure
            httpOnly: true,
            raw: false,
            sameSite: Cookie::SAMESITE_LAX,
        );
    }
}
