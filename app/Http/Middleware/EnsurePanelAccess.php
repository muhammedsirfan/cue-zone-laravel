<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Restricts a route group to members of a given panel. The super-admin passes
 * every panel; any other user must belong to the exact panel. This is the hard
 * boundary that isolates panels from one another (a staff user cannot reach the
 * admin surface even if they hold an overlapping permission).
 *
 * Usage: `->middleware('panel:admin')`.
 */
final class EnsurePanelAccess
{
    public function handle(Request $request, Closure $next, string $panel): Response
    {
        $user = $request->user();

        if ($user !== null && ($user->isSuperAdmin() || $user->panel()?->value === $panel)) {
            return $next($request);
        }

        abort(Response::HTTP_FORBIDDEN);
    }
}
