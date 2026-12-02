<?php

namespace Sd\TimeClock\Domain;

use DateTimeImmutable;

/**
 * Port: storage of enrolled devices. Tokens are only ever seen as hashes.
 */
interface DeviceRepository
{
    public function create(string $name, string $tokenHash, ?int $enrolledBy): Device;

    /** The device with this token hash, or null when unknown or revoked. */
    public function findEnrolledByTokenHash(string $tokenHash): ?Device;

    public function find(int $id): ?Device;

    /** @return list<Device> oldest first */
    public function all(): array;

    public function rename(int $id, string $name): ?Device;

    /** Marks the device as revoked; a revoked device keeps its first revocation time. */
    public function revoke(int $id, DateTimeImmutable $at): ?Device;

    public function markUsed(int $id, DateTimeImmutable $at): void;
}
