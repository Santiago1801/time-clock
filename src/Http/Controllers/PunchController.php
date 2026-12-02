<?php

namespace Sd\TimeClock\Http\Controllers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Sd\TimeClock\Application\Exceptions\PunchDenied;
use Sd\TimeClock\Application\RecordKioskPunch;
use Sd\TimeClock\Domain\Exceptions\PunchRejected;
use Sd\TimeClock\Http\DeviceCookie;
use Sd\TimeClock\Http\PunchErrorResponse;
use Sd\TimeClock\Http\Requests\PunchRequest;
use Sd\TimeClock\Http\Time;

/**
 * Kiosk punch. The device comes only from the cookie and the employee only
 * from the code + PIN; the session user plays no part.
 */
final class PunchController
{
    public function __invoke(PunchRequest $request, RecordKioskPunch $recordKioskPunch): JsonResponse
    {
        try {
            $result = $recordKioskPunch->handle(
                deviceToken: DeviceCookie::token($request),
                employeeCode: $request->employeeCode(),
                pin: $request->pin(),
                type: $request->punchType(),
                ip: $request->ip(),
            );
        } catch (PunchDenied|PunchRejected $error) {
            return PunchErrorResponse::from($error);
        }

        $punch = $result->punch;

        return new JsonResponse([
            'employee' => ['name' => $this->employeeName((int) $punch->userId)],
            'type' => $punch->type->value,
            'occurred_at' => Time::iso($punch->occurredAt),
        ], 201);
    }

    private function employeeName(int $userId): ?string
    {
        /** @var class-string<Model> $model */
        $model = config('time-clock.user_model');

        return $model::query()->find($userId)?->getAttribute('name');
    }
}
