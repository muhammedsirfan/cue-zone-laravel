<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Restricts a route group to "main" users — holders of a built-in role. The
 * roles/users/permissions management surface is only ever available to main
 * users; sub-users (dynamic sub-roles) are blocked entirely.
 *
 * Usage: `->middleware('main')`.
 */
final class EnsureMainUser
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless((bool) $request->user()?->isMainUser(), Response::HTTP_FORBIDDEN);

        return $next($request);
    }
}
