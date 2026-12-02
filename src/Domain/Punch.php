<?php

namespace Sd\TimeClock\Domain;

use DateTimeImmutable;

/**
 * A recorded punch as seen by the domain. Persistence details stay outside.
 */
final class Punch
{
    public function __construct(
        public readonly PunchType $type,
        public readonly DateTimeImmutable $occurredAt,
        public readonly ?int $id = null,
        public readonly ?int $userId = null,
        public readonly ?int $deviceId = null,
        public readonly ?string $ip = null,
        public readonly PunchStatus $status = PunchStatus::Ok,
    ) {
    }
}
