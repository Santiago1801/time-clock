<?php

namespace Sd\TimeClock\Http;

use Illuminate\Http\JsonResponse;
use Sd\TimeClock\Application\Exceptions\DeviceNotEnrolled;
use Sd\TimeClock\Application\Exceptions\InvalidCredentials;
use Sd\TimeClock\Application\Exceptions\PunchDenied;
use Sd\TimeClock\Application\Exceptions\TooManyAttempts;
use Sd\TimeClock\Domain\Exceptions\AlreadyClockedIn;
use Sd\TimeClock\Domain\Exceptions\NotClockedIn;
use Sd\TimeClock\Domain\Exceptions\PunchRejected;

/**
 * Maps refused punches to `{message, code}` JSON with a stable code and a
 * message translated to the app locale.
 */
final class PunchErrorResponse
{
    public static function from(PunchDenied|PunchRejected $error): JsonResponse
    {
        [$status, $code] = match (true) {
            $error instanceof DeviceNotEnrolled => [403, 'device_not_enrolled'],
            $error instanceof TooManyAttempts => [429, 'too_many_attempts'],
            $error instanceof InvalidCredentials => [422, 'invalid_credentials'],
            $error instanceof AlreadyClockedIn => [422, 'already_clocked_in'],
            $error instanceof NotClockedIn => [422, 'not_clocked_in'],
            default => [422, 'punch_rejected'],
        };

        return new JsonResponse(['message' => self::message($code, $error->getMessage()), 'code' => $code], $status);
    }

    /** Translated message for the code (`time-clock::messages.errors.*`). */
    private static function message(string $code, string $fallback): string
    {
        $key = 'time-clock::messages.errors.'.$code;
        $message = __($key);

        return is_string($message) && $message !== $key ? $message : $fallback;
    }
}
