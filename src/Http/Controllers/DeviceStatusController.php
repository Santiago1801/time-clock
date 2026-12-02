<?php

namespace Sd\TimeClock\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Sd\TimeClock\Application\ManageDevices;
use Sd\TimeClock\Http\DeviceCookie;

/**
 * Tells the kiosk whether this browser is an enrolled device. Needs no
 * login and never reveals anything beyond the device's own name.
 */
final class DeviceStatusController
{
    public function __invoke(Request $request, ManageDevices $devices): JsonResponse
    {
        $device = $devices->resolve(DeviceCookie::token($request));

        return new JsonResponse($device === null
            ? ['enrolled' => false]
            : ['enrolled' => true, 'name' => $device->name]);
    }
}
