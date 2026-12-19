<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * The API twin of {@see EnsureUserIsActive}: refuses a staff token whose owner
 * was disabled or erased after the token was issued.
 *
 * `auth:sanctum` only proves the token exists. Without this, disabling a staff
 * user in the dashboard would evict their browser session but leave every token
 * they ever issued working. The presented token is deleted on refusal, and the
 * 401 gains `request_id` through `ApiErrorBody` like every `api/*` error.
 */
final class EnsureStaffIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || $user->isAccountActive()) {
            return $next($request);
        }

        $token = $user->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        abort(Response::HTTP_UNAUTHORIZED, 'Your account has been disabled.');
    }
}
