<?php

namespace Sd\TimeClock\Infrastructure;

use DateTimeImmutable;
use Sd\TimeClock\Domain\Device;
use Sd\TimeClock\Domain\DeviceRepository;
use Sd\TimeClock\Models\Device as DeviceModel;

final class EloquentDeviceRepository implements DeviceRepository
{
    public function create(string $name, string $tokenHash, ?int $enrolledBy): Device
    {
        $model = DeviceModel::query()->create([
            'name' => $name,
            'token_hash' => $tokenHash,
            'enrolled_by' => $enrolledBy,
        ]);

        return $this->toDomain($model->refresh());
    }

    public function findEnrolledByTokenHash(string $tokenHash): ?Device
    {
        $model = DeviceModel::query()
            ->where('token_hash', $tokenHash)
            ->whereNull('revoked_at')
            ->first();

        return $model ? $this->toDomain($model) : null;
    }

    public function find(int $id): ?Device
    {
        $model = DeviceModel::query()->find($id);

        return $model ? $this->toDomain($model) : null;
    }

    public function all(): array
    {
        return DeviceModel::query()
            ->orderBy('id')
            ->get()
            ->map(fn (DeviceModel $model) => $this->toDomain($model))
            ->all();
    }

    public function rename(int $id, string $name): ?Device
    {
        $model = DeviceModel::query()->find($id);
        if ($model === null) {
            return null;
        }

        $model->name = $name;
        $model->save();

        return $this->toDomain($model);
    }

    public function revoke(int $id, DateTimeImmutable $at): ?Device
    {
        $model = DeviceModel::query()->find($id);
        if ($model === null) {
            return null;
        }

        if ($model->revoked_at === null) {
            $model->revoked_at = $at;
            $model->save();
        }

        return $this->toDomain($model);
    }

    public function markUsed(int $id, DateTimeImmutable $at): void
    {
        $model = DeviceModel::query()->find($id);
        if ($model === null) {
            return;
        }

        $model->last_used_at = $at;
        $model->save();
    }

    private function toDomain(DeviceModel $model): Device
    {
        return new Device(
            id: $model->id,
            name: $model->name,
            lastUsedAt: $model->last_used_at,
            revokedAt: $model->revoked_at,
            enrolledBy: $model->enrolled_by,
            createdAt: $model->created_at?->toImmutable(),
        );
    }
}
