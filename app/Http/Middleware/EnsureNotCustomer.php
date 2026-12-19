<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The mirror of {@see EnsureCustomer} for the staff API: only a dashboard user
 * may reach a route written for dashboard users.
 *
 * `auth:sanctum` accepts a token for any tokenable model, so this names the one
 * model that passes instead of excluding the ones that exist today: a model a
 * project adds later is refused until it is allowed here on purpose. The alias
 * keeps its name so route files do not change.
 */
final class EnsureNotCustomer
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user() instanceof User) {
            throw new AuthenticationException;
        }

        return $next($request);
    }
}
