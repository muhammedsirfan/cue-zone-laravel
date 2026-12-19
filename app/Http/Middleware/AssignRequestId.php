<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gives every `api/*` request an id the client can quote and the server can log.
 *
 * Global rather than on the `api` group: a 404 for an unknown `api/*` path never
 * reaches route middleware, and it still has to carry the id. Browser routes skip
 * it, where a request id would only be noise.
 *
 * A client-supplied id is accepted only when it is a UUID or ULID. Anything else
 * is replaced, so an arbitrary string can never reach a log line or a response
 * header.
 */
final class AssignRequestId
{
    public const string HEADER = 'X-Request-Id';

    public const string ATTRIBUTE = 'request_id';

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->is('api/*')) {
            return $next($request);
        }

        $id = $this->acceptable($request->header(self::HEADER)) ?? (string) Str::uuid7();

        $request->attributes->set(self::ATTRIBUTE, $id);
        Log::withContext([self::ATTRIBUTE => $id]);

        $response = $next($request);
        $response->headers->set(self::HEADER, $id);

        return $response;
    }

    private function acceptable(mixed $candidate): ?string
    {
        if (! is_string($candidate)) {
            return null;
        }

        $candidate = mb_trim($candidate);

        return Str::isUuid($candidate) || Str::isUlid($candidate) ? $candidate : null;
    }
}
