<?php

namespace Sd\TimeClock\Http\Middleware;

use Closure;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Requires the configured admin Gate ability (read per request, so it also
 * works with cached routes and runtime config changes).
 */
final class AuthorizeAdmin
{
    public function __construct(private readonly Gate $gate)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $this->gate->forUser($request->user())->authorize(config('time-clock.admin_ability'));

        return $next($request);
    }
}
