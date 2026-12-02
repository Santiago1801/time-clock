<?php

namespace Sd\TimeClock\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Sd\TimeClock\Application\Exceptions\DeviceNotEnrolled;
use Sd\TimeClock\Application\ManageDevices;
use Sd\TimeClock\Http\DeviceCookie;
use Sd\TimeClock\Http\PunchErrorResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Answers 403 before any input validation when the browser does not carry
 * an enrolled device cookie. The punch use case checks it again.
 */
final class EnsureDeviceIsEnrolled
{
    public function __construct(private readonly ManageDevices $devices)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->devices->resolve(DeviceCookie::token($request)) === null) {
            return PunchErrorResponse::from(new DeviceNotEnrolled());
        }

        return $next($request);
    }
}
