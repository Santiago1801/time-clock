<?php

namespace Sd\TimeClock\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Hands the kiosk the current session's CSRF token, so a page left open past
 * the session lifetime can keep punching without a reload. Needs no login and
 * no enrolled device: the token only proves same-origin, never identity.
 */
final class CsrfTokenController
{
    public function __invoke(Request $request): JsonResponse
    {
        return new JsonResponse(['token' => $request->session()->token()], 200, [
            'Cache-Control' => 'no-store',
        ]);
    }
}
