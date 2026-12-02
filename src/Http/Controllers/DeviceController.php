<?php

namespace Sd\TimeClock\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Sd\TimeClock\Application\ManageDevices;
use Sd\TimeClock\Domain\Device;
use Sd\TimeClock\Http\DeviceCookie;
use Sd\TimeClock\Http\Requests\DeviceNameRequest;
use Sd\TimeClock\Http\Time;

/**
 * Admin endpoints for kiosk devices.
 */
final class DeviceController
{
    public function __construct(private readonly ManageDevices $devices)
    {
    }

    /** Enrolls the browser making this request. */
    public function enroll(DeviceNameRequest $request): JsonResponse
    {
        $enrolled = $this->devices->enroll($request->deviceName(), $request->user()?->getAuthIdentifier());

        return (new JsonResponse(['device' => $this->present($enrolled->device, $enrolled->device->id)], 201))
            ->withCookie(DeviceCookie::make($enrolled->token));
    }

    public function index(Request $request): JsonResponse
    {
        $currentId = $this->devices->resolve(DeviceCookie::token($request))?->id;

        return new JsonResponse([
            'devices' => array_map(fn (Device $device) => $this->present($device, $currentId), $this->devices->list()),
        ]);
    }

    public function update(DeviceNameRequest $request, int $device): JsonResponse
    {
        $renamed = $this->devices->rename($device, $request->deviceName()) ?? abort(404);

        return new JsonResponse(['device' => $this->present($renamed, null)]);
    }

    public function revoke(int $device): JsonResponse
    {
        $revoked = $this->devices->revoke($device) ?? abort(404);

        return new JsonResponse(['device' => $this->present($revoked, null)]);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Device $device, ?int $currentId): array
    {
        return [
            'id' => $device->id,
            'name' => $device->name,
            'last_used_at' => Time::iso($device->lastUsedAt),
            'revoked_at' => Time::iso($device->revokedAt),
            'enrolled_by' => $device->enrolledBy,
            'created_at' => Time::iso($device->createdAt),
            'is_current' => $currentId !== null && $device->id === $currentId,
        ];
    }
}
