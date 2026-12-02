<?php

namespace Sd\TimeClock\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use Sd\TimeClock\Domain\Punch;
use Sd\TimeClock\Domain\PunchEventRepository;
use Sd\TimeClock\Domain\PunchType;
use Sd\TimeClock\Models\PunchEvent;

final class EloquentPunchEventRepository implements PunchEventRepository
{
    public function lastForUser(int $userId): ?Punch
    {
        $event = PunchEvent::query()
            ->where('user_id', $userId)
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->first();

        return $event ? $this->toDomain($event) : null;
    }

    public function between(DateTimeImmutable $from, DateTimeImmutable $until, ?int $userId = null): array
    {
        return PunchEvent::query()
            ->where('occurred_at', '>=', $this->utc($from))
            ->where('occurred_at', '<', $this->utc($until))
            ->when($userId !== null, fn ($query) => $query->where('user_id', $userId))
            ->orderBy('occurred_at')
            ->orderBy('id')
            ->get()
            ->map(fn (PunchEvent $event) => $this->toDomain($event))
            ->all();
    }

    public function allForUser(int $userId): array
    {
        return PunchEvent::query()
            ->where('user_id', $userId)
            ->orderBy('occurred_at')
            ->orderBy('id')
            ->get()
            ->map(fn (PunchEvent $event) => $this->toDomain($event))
            ->all();
    }

    public function findMany(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return PunchEvent::query()
            ->whereKey(array_values(array_unique($ids)))
            ->orderBy('occurred_at')
            ->orderBy('id')
            ->get()
            ->map(fn (PunchEvent $event) => $this->toDomain($event))
            ->all();
    }

    public function firstForUserFrom(int $userId, DateTimeImmutable $from): ?Punch
    {
        $event = PunchEvent::query()
            ->where('user_id', $userId)
            ->where('occurred_at', '>=', $this->utc($from))
            ->orderBy('occurred_at')
            ->orderBy('id')
            ->first();

        return $event ? $this->toDomain($event) : null;
    }

    public function append(
        int $userId,
        PunchType $type,
        DateTimeImmutable $occurredAt,
        ?int $deviceId = null,
        ?string $ip = null,
    ): Punch {
        $event = PunchEvent::create([
            'user_id' => $userId,
            'type' => $type,
            'occurred_at' => $occurredAt,
            'device_id' => $deviceId,
            'ip' => $ip,
        ]);

        return $this->toDomain($event->refresh());
    }

    /** Same text format the UtcDateTime cast stores, so comparisons are exact. */
    private function utc(DateTimeImmutable $instant): string
    {
        return $instant->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    private function toDomain(PunchEvent $event): Punch
    {
        return new Punch(
            type: $event->type,
            occurredAt: $event->occurred_at,
            id: $event->id,
            userId: $event->user_id,
            deviceId: $event->device_id,
            ip: $event->ip,
            status: $event->status,
        );
    }
}
