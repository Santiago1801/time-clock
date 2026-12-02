<?php

namespace Sd\TimeClock\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Sd\TimeClock\Domain\PunchStatus;
use Sd\TimeClock\Domain\PunchType;
use Sd\TimeClock\Models\Casts\UtcDateTime;
use Sd\TimeClock\Models\Exceptions\ImmutablePunchEvent;

/**
 * Append-only punch record. Once persisted it can never be updated or deleted.
 *
 * Note: query-builder mass operations (e.g. `PunchEvent::query()->update()`)
 * bypass model methods; use database permissions if that must be enforced.
 *
 * @property int $id
 * @property int $user_id
 * @property PunchType $type
 * @property CarbonImmutable $occurred_at
 * @property int|null $device_id
 * @property string|null $ip
 * @property PunchStatus $status
 */
class PunchEvent extends Model
{
    protected $table = 'punch_events';

    protected $fillable = [
        'user_id',
        'type',
        'occurred_at',
        'device_id',
        'ip',
        'status',
    ];

    protected $attributes = [
        'status' => 'ok',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'device_id' => 'integer',
            'type' => PunchType::class,
            'status' => PunchStatus::class,
            'occurred_at' => UtcDateTime::class,
        ];
    }

    public function save(array $options = []): bool
    {
        if ($this->exists) {
            throw ImmutablePunchEvent::cannotUpdate();
        }

        return parent::save($options);
    }

    public function delete(): ?bool
    {
        throw ImmutablePunchEvent::cannotDelete();
    }
}
