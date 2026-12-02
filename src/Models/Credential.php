<?php

namespace Sd\TimeClock\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Sd\TimeClock\Models\Casts\UtcDateTime;

/**
 * An employee's kiosk credential (employee code + hashed PIN + lockout state).
 *
 * @property int $id
 * @property int $user_id
 * @property string $employee_code
 * @property string $pin_hash
 * @property int $failed_attempts
 * @property CarbonImmutable|null $locked_until
 */
class Credential extends Model
{
    protected $table = 'time_clock_credentials';

    protected $fillable = [
        'user_id',
        'employee_code',
        'pin_hash',
    ];

    protected $hidden = [
        'pin_hash',
    ];

    protected $attributes = [
        'failed_attempts' => 0,
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'failed_attempts' => 'integer',
            'locked_until' => UtcDateTime::class,
        ];
    }
}
