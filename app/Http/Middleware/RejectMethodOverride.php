<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\FoundationApiError;
use App\Support\Api\ApiException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuses a `_method` field or an `X-HTTP-Method-Override` header on the `api`
 * group. Laravel honours both when it matches a route, so a POST could reach a
 * DELETE route past whatever guards only the POST. The browser's web forms keep
 * `_method`: they have no other way to send PUT or DELETE.
 */
final class RejectMethodOverride
{
    public const string HEADER = 'X-HTTP-Method-Override';

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->has('_method') || $request->headers->has(self::HEADER)) {
            throw ApiException::of(FoundationApiError::MethodOverrideNotAllowed);
        }

        return $next($request);
    }
}
