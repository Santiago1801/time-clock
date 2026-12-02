<?php

namespace Sd\TimeClock\Application;

use Sd\TimeClock\Domain\Clock;
use Sd\TimeClock\Domain\Device;
use Sd\TimeClock\Domain\DeviceRepository;
use Sd\TimeClock\Domain\DeviceToken;
use SensitiveParameter;

/**
 * Admin use cases for kiosk devices: enroll, list, rename, revoke.
 */
final class ManageDevices
{
    public function __construct(
        private readonly DeviceRepository $devices,
        private readonly Clock $clock,
    ) {
    }

    public function enroll(string $name, ?int $enrolledBy): EnrolledDevice
    {
        $token = DeviceToken::generate();

        $device = $this->devices->create($name, DeviceToken::hash($token), $enrolledBy);

        return new EnrolledDevice($device, $token);
    }

    /** The enrolled (not revoked) device holding this token, if any. */
    public function resolve(#[SensitiveParameter] ?string $token): ?Device
    {
        if ($token === null || $token === '') {
            return null;
        }

        return $this->devices->findEnrolledByTokenHash(DeviceToken::hash($token));
    }

    /** @return list<Device> */
    public function list(): array
    {
        return $this->devices->all();
    }

    public function rename(int $id, string $name): ?Device
    {
        return $this->devices->rename($id, $name);
    }

    public function revoke(int $id): ?Device
    {
        return $this->devices->revoke($id, $this->clock->now());
    }
}
