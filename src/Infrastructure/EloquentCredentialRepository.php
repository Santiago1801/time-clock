<?php

namespace Sd\TimeClock\Infrastructure;

use Sd\TimeClock\Domain\Credential;
use Sd\TimeClock\Domain\CredentialRepository;
use Sd\TimeClock\Models\Credential as CredentialModel;

final class EloquentCredentialRepository implements CredentialRepository
{
    public function findByEmployeeCode(string $employeeCode): ?Credential
    {
        $model = CredentialModel::query()->where('employee_code', $employeeCode)->first();

        return $model ? $this->toDomain($model) : null;
    }

    public function findByUserId(int $userId): ?Credential
    {
        $model = CredentialModel::query()->where('user_id', $userId)->first();

        return $model ? $this->toDomain($model) : null;
    }

    public function all(): array
    {
        return CredentialModel::query()
            ->orderBy('employee_code')
            ->get()
            ->map(fn (CredentialModel $model) => $this->toDomain($model))
            ->all();
    }

    public function put(int $userId, string $employeeCode, string $pinHash): Credential
    {
        $model = CredentialModel::query()->firstOrNew(['user_id' => $userId]);
        $model->employee_code = $employeeCode;
        $model->pin_hash = $pinHash;
        $model->failed_attempts = 0;
        $model->locked_until = null;
        $model->save();

        return $this->toDomain($model);
    }

    public function saveAttempts(Credential $credential): void
    {
        $model = CredentialModel::query()->where('user_id', $credential->userId)->first();
        if ($model === null) {
            return;
        }

        $model->failed_attempts = $credential->failedAttempts;
        $model->locked_until = $credential->lockedUntil;
        $model->save();
    }

    private function toDomain(CredentialModel $model): Credential
    {
        return new Credential(
            userId: $model->user_id,
            employeeCode: $model->employee_code,
            pinHash: $model->pin_hash,
            failedAttempts: $model->failed_attempts,
            lockedUntil: $model->locked_until,
        );
    }
}
