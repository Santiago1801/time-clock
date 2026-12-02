<?php

namespace Sd\TimeClock\Domain;

/**
 * A person of the consumer app's user model, as the time clock sees it.
 */
final class Employee
{
    public function __construct(
        public readonly int $id,
        public readonly string $name,
    ) {
    }
}
