<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\FoundationApiError;
use App\Support\Api\ApiException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Answers 503 on the customer API while `mobile.maintenance.active` is on.
 *
 * The check runs ahead of authentication, so the app is told even with an
 * expired token. `GET api/v1/app/status` sits outside the customer group on
 * purpose: it is how the app learns that maintenance is on and what to show.
 */
final class RejectDuringMaintenance
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('mobile.maintenance.active')) {
            return $next($request);
        }

        // Runs ahead of `SetApiLocale`, so the message is negotiated here.
        app()->setLocale(SetApiLocale::negotiate($request) ?? (string) config('app.fallback_locale'));

        $message = config('mobile.maintenance.message');

        throw ApiException::of(
            FoundationApiError::Maintenance,
            message: is_string($message) && $message !== '' ? $message : null,
            headers: ['X-Maintenance-Mode' => 'true'],
            extra: ['maintenance' => true],
        );
    }
}
