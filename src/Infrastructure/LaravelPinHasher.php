<?php

namespace Sd\TimeClock\Infrastructure;

use Illuminate\Contracts\Hashing\Hasher;
use Sd\TimeClock\Domain\PinHasher;

final class LaravelPinHasher implements PinHasher
{
    public function __construct(private readonly Hasher $hasher)
    {
    }

    public function hash(string $pin): string
    {
        return $this->hasher->make($pin);
    }

    public function check(string $pin, string $hash): bool
    {
        return $this->hasher->check($pin, $hash);
    }
}
