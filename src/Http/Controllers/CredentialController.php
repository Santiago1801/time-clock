<?php

namespace Sd\TimeClock\Http\Controllers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Sd\TimeClock\Application\EmployeeListing;
use Sd\TimeClock\Application\ManageCredentials;
use Sd\TimeClock\Http\Requests\SetCredentialRequest;
use Sd\TimeClock\Http\Time;

/**
 * Admin endpoints for employee codes and PINs.
 */
final class CredentialController
{
    public function __construct(private readonly ManageCredentials $credentials)
    {
    }

    /** Employees with a credential and their lock state. Never the PIN hash. */
    public function index(EmployeeListing $listing): JsonResponse
    {
        return new JsonResponse([
            'credentials' => array_map(
                fn (array $row) => array_merge($row, ['locked_until' => Time::iso($row['locked_until'])]),
                $listing->credentials(),
            ),
        ]);
    }

    public function update(SetCredentialRequest $request, int $user): JsonResponse
    {
        $this->ensureUserExists($user);

        $credential = $this->credentials->set($user, $request->employeeCode(), $request->pin());

        return new JsonResponse(['credential' => [
            'user_id' => $credential->userId,
            'employee_code' => $credential->employeeCode,
        ]]);
    }

    public function unlock(int $user): JsonResponse
    {
        if (! $this->credentials->unlock($user)) {
            abort(404);
        }

        return new JsonResponse(['credential' => ['user_id' => $user, 'failed_attempts' => 0, 'locked_until' => null]]);
    }

    private function ensureUserExists(int $userId): void
    {
        /** @var class-string<Model> $model */
        $model = config('time-clock.user_model');

        if (! $model::query()->whereKey($userId)->exists()) {
            abort(404);
        }
    }
}
