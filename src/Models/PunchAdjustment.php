<?php

namespace Sd\TimeClock\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Sd\TimeClock\Domain\AdjustmentAction;
use Sd\TimeClock\Domain\PunchType;
use Sd\TimeClock\Models\Casts\UtcDateTime;
use Sd\TimeClock\Models\Exceptions\ImmutablePunchAdjustment;

/**
 * Append-only audited correction. Once persisted it can never be updated or
 * deleted. Nothing is mass assignable: rows are written by the repository.
 *
 * Note: query-builder mass operations bypass model methods; use database
 * permissions if that must be enforced.
 *
 * @property int $id
 * @property AdjustmentAction $action
 * @property int $user_id
 * @property int|null $punch_event_id
 * @property int|null $adjustment_id
 * @property PunchType|null $type
 * @property CarbonImmutable|null $occurred_at
 * @property string $reason
 * @property int $created_by
 * @property CarbonImmutable $created_at
 */
class PunchAdjustment extends Model
{
    protected $table = 'punch_adjustments';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'action' => AdjustmentAction::class,
            'user_id' => 'integer',
            'punch_event_id' => 'integer',
            'adjustment_id' => 'integer',
            'type' => PunchType::class,
            'occurred_at' => UtcDateTime::class,
            'created_by' => 'integer',
            'created_at' => UtcDateTime::class,
            'updated_at' => UtcDateTime::class,
        ];
    }

    public function save(array $options = []): bool
    {
        if ($this->exists) {
            throw ImmutablePunchAdjustment::cannotUpdate();
        }

        return parent::save($options);
    }

    public function delete(): ?bool
    {
        throw ImmutablePunchAdjustment::cannotDelete();
    }
}
