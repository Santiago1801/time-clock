<?php

namespace Sd\TimeClock\Tests\Support;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Str;

/**
 * Stand-in for the consumer app's user model (`App\User`).
 */
final class User extends Authenticatable
{
    protected $table = 'users';

    protected $guarded = [];

    public static function named(string $name): self
    {
        return self::query()->create([
            'name' => $name,
            'email' => Str::uuid().'@example.test',
            'password' => 'not-used',
        ]);
    }
}
