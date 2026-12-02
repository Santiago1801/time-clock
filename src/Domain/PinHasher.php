<?php

namespace Sd\TimeClock\Domain;

/**
 * Port: one-way hashing of PINs.
 */
interface PinHasher
{
    public function hash(string $pin): string;

    public function check(string $pin, string $hash): bool;
}
