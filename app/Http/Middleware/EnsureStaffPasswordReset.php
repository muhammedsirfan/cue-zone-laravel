<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Takes the staff self-service password reset out of service when
 * `security.staff_password_reset` is off. A middleware rather than a
 * conditional route group, so the flag is read per request and the route names
 * the login page and generated URLs depend on still resolve.
 *
 * Usage: `->middleware('staff.reset')`.
 */
final class EnsureStaffPasswordReset
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(config('security.staff_password_reset'), Response::HTTP_NOT_FOUND);

        return $next($request);
    }
}
