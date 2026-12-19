<?php

declare(strict_types=1);

namespace App\Support\Api;

use App\Enums\FoundationApiError;
use App\Http\Middleware\AssignRequestId;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * The last touch on an `api/*` error response: a `code` and `meta` on every
 * error, the request id the client can quote, and no internals in a production 404.
 *
 * An `ApiException` brings its own code and meta. A framework error (401, 403,
 * 404, 405, 419, 422, 429, 500, ...) gets the generic code for its status, and a
 * 429 repeats its `Retry-After` as `meta.retry_after`. A JSON error body that
 * already carries a string `code` (or a `meta`) keeps it, with its other keys
 * untouched.
 *
 * A 405 in production says the same thing too: the framework's message lists
 * the methods the route supports.
 *
 * Laravel words a model-binding miss as `No query results for model [App\Models\X]`,
 * which names our classes to anyone who guesses an id. In production every 404
 * says the same thing.
 */
final class ApiErrorBody
{
    public static function decorate(Response $response, Throwable $exception, Request $request): Response
    {
        if (! $request->is('api/*') || ! $response instanceof JsonResponse || $response->getStatusCode() < 400) {
            return $response;
        }

        $payload = $response->getData(true);

        if (! is_array($payload)) {
            return $response;
        }

        $status = $response->getStatusCode();

        if (! $exception instanceof ApiException) {
            if ($status === Response::HTTP_NOT_FOUND && ! config('app.debug')) {
                $payload['message'] = 'Not found.';
            }

            if ($status === Response::HTTP_METHOD_NOT_ALLOWED && ! config('app.debug')) {
                $payload['message'] = __('api.method_not_allowed');
            }

            if (! is_string($payload['code'] ?? null)) {
                $payload['code'] = FoundationApiError::forStatus($status)->value;
            }

            if (! array_key_exists('meta', $payload)) {
                $payload['meta'] = self::frameworkMeta($response);
            }
        }

        $id = $request->attributes->get(AssignRequestId::ATTRIBUTE);

        if (is_string($id)) {
            $payload['request_id'] = $id;
        }

        $response->setData($payload);

        return $response;
    }

    /** @return array{retry_after: int}|null */
    private static function frameworkMeta(JsonResponse $response): ?array
    {
        $retryAfter = $response->headers->get('Retry-After');

        if ($response->getStatusCode() !== Response::HTTP_TOO_MANY_REQUESTS || ! is_numeric($retryAfter)) {
            return null;
        }

        return ['retry_after' => (int) $retryAfter];
    }
}
