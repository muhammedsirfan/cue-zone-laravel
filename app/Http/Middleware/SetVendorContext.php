<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Tenancy\VendorContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Points the vendor context at the signed-in user's vendor, or clears it.
 *
 * Runs on every web request, signed in or not, so a database connection reused
 * across requests (tests, long-lived workers) never carries the previous
 * request's vendor into the next one.
 */
final readonly class SetVendorContext
{
    public function __construct(private VendorContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        $this->context->set($user?->isVendorUser() === true ? $user->vendor : null);

        return $next($request);
    }
}
