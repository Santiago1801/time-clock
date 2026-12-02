<?php

namespace Sd\TimeClock\Http;

use Illuminate\Http\JsonResponse;
use Sd\TimeClock\Domain\Exceptions\AdjustmentRejected;

/**
 * Maps refused corrections to `{message, code}` JSON, the message translated
 * to the app locale (`time-clock::messages.errors.{code}`).
 */
final class AdjustmentErrorResponse
{
    public static function from(AdjustmentRejected $error): JsonResponse
    {
        $status = $error->errorCode === AdjustmentRejected::SELF_ADJUSTMENT ? 403 : 422;
        $key = 'time-clock::messages.errors.'.$error->errorCode;
        $message = __($key, $error->context);

        return new JsonResponse([
            'message' => is_string($message) && $message !== $key ? $message : $error->getMessage(),
            'code' => $error->errorCode,
        ], $status);
    }
}
