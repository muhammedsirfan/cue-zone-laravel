<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Customer;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guards every authenticated customer route.
 *
 * `auth:sanctum` accepts any token, so a staff token would otherwise pass. The
 * account is re-checked on every request rather than at login only, because
 * disabling or erasing a customer has to take effect on tokens already issued.
 */
final class EnsureCustomer
{
    public function handle(Request $request, Closure $next): Response
    {
        $customer = $request->user();

        if (! $customer instanceof Customer || ! $customer->isActive()) {
            throw new AuthenticationException;
        }

        $token = $customer->currentAccessToken();

        if ($token === null || ! $token->can('customer')) {
            throw new AuthenticationException;
        }

        return $next($request);
    }
}
