<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Tenancy\VendorContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RequireVendorStaff
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($user?->isVendorUser() && $user->vendorAllowsSignIn(), 403);

        return app(VendorContext::class)->run($user->vendor, fn () => $next($request));
    }
}
