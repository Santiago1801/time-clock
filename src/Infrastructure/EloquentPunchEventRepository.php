<?php

namespace Sd\TimeClock\Infrastructure;

use DateTimeImmutable;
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
