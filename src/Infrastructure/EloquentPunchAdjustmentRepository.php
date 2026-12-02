<?php

namespace Sd\TimeClock\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use Sd\TimeClock\Domain\Adjustment;
use Sd\TimeClock\Domain\AdjustmentAction;
use Sd\TimeClock\Domain\PunchAdjustmentRepository;
use Sd\TimeClock\Models\PunchAdjustment;

final class EloquentPunchAdjustmentRepository implements PunchAdjustmentRepository
{
    public function forUsers(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        return PunchAdjustment::query()
            ->whereIn('user_id', array_values(array_unique($userIds)))
            ->orderBy('id')
            ->get()
            ->map(fn (PunchAdjustment $model) => $this->toDomain($model))
            ->all();
    }

    public function userIdsWithTimesBetween(DateTimeImmutable $from, DateTimeImmutable $until, ?int $userId = null): array
    {
        return PunchAdjustment::query()
            ->whereIn('action', [AdjustmentAction::Add->value, AdjustmentAction::Retime->value])
            ->where('occurred_at', '>=', $this->utc($from))
            ->where('occurred_at', '<', $this->utc($until))
            ->when($userId !== null, fn ($query) => $query->where('user_id', $userId))
            ->distinct()
            ->pluck('user_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    public function createdBetween(DateTimeImmutable $from, DateTimeImmutable $until, ?int $userId = null): array
    {
        return PunchAdjustment::query()
            ->where('created_at', '>=', $this->utc($from))
            ->where('created_at', '<', $this->utc($until))
            ->when($userId !== null, fn ($query) => $query->where('user_id', $userId))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (PunchAdjustment $model) => $this->toDomain($model))
            ->all();
    }

    public function findMany(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $found = [];
        foreach (PunchAdjustment::query()->whereKey(array_values(array_unique($ids)))->get() as $model) {
            $found[$model->id] = $this->toDomain($model);
        }

        return $found;
    }

    public function append(Adjustment $adjustment): Adjustment
    {
        $model = new PunchAdjustment();
        $model->forceFill([
            'action' => $adjustment->action,
            'user_id' => $adjustment->userId,
            'punch_event_id' => $adjustment->punchEventId,
            'adjustment_id' => $adjustment->targetAdjustmentId,
            'type' => $adjustment->type,
            'occurred_at' => $adjustment->occurredAt,
            'reason' => $adjustment->reason,
            'created_by' => $adjustment->createdBy,
            'created_at' => $adjustment->createdAt,
            'updated_at' => $adjustment->createdAt,
        ])->save();

        return $this->toDomain($model->refresh());
    }

    /** Same text format the UtcDateTime cast stores, so comparisons are exact. */
    private function utc(DateTimeImmutable $instant): string
    {
        return $instant->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    private function toDomain(PunchAdjustment $model): Adjustment
    {
        return new Adjustment(
            action: $model->action,
            userId: $model->user_id,
            reason: $model->reason,
            createdBy: $model->created_by,
            createdAt: $model->created_at,
            punchEventId: $model->punch_event_id,
            targetAdjustmentId: $model->adjustment_id,
            type: $model->type,
            occurredAt: $model->occurred_at,
            id: $model->id,
        );
    }
}
