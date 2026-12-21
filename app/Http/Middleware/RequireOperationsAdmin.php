<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\FoundationRole;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RequireOperationsAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->user()?->hasRole(FoundationRole::Admin->value), 403);

        return $next($request);
    }
}
