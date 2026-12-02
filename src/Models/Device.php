<?php

namespace Sd\TimeClock\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Sd\TimeClock\Models\Casts\UtcDateTime;

/**
 * An enrolled kiosk device. Only the SHA-256 hash of its token is stored.
 *
 * @property int $id
 * @property string $name
 * @property string $token_hash
 * @property CarbonImmutable|null $last_used_at
 * @property CarbonImmutable|null $revoked_at
 * @property int|null $enrolled_by
 */
class Device extends Model
{
    protected $table = 'time_clock_devices';

    protected $fillable = [
        'name',
        'token_hash',
        'enrolled_by',
    ];

    protected $hidden = [
        'token_hash',
    ];

    protected function casts(): array
    {
        return [
            'enrolled_by' => 'integer',
            'last_used_at' => UtcDateTime::class,
            'revoked_at' => UtcDateTime::class,
        ];
    }
}
