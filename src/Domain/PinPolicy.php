<?php

namespace Sd\TimeClock\Domain;

/**
 * A PIN is only digits, within a configured length range.
 */
final class PinPolicy
{
    public function __construct(
        private readonly int $minLength = 4,
        private readonly int $maxLength = 8,
    ) {
    }

    public function isValid(string $pin): bool
    {
        return preg_match($this->pattern(), $pin) === 1;
    }

    /** PCRE pattern; `D` keeps `$` from accepting a trailing newline. */
    public function pattern(): string
    {
        return "/^[0-9]{{$this->minLength},{$this->maxLength}}$/D";
    }
}
