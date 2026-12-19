<?php

declare(strict_types=1);

namespace App\Support\Api;

use App\Contracts\ApiErrorCode;
use App\Enums\FoundationApiError;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Lang;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * A coded `api/*` error: `{message, code, meta}`, to which `ApiErrorBody` adds
 * the `request_id`. Throw it for every error the contract gives a code, so the
 * body never depends on the debug flag (the framework's JSON for an
 * `HttpException` carries the trace while debugging).
 */
final class ApiException extends HttpException
{
    /**
     * @param  array<string, mixed>  $meta
     * @param  array<string, string>  $headers
     * @param  array<string, mixed>  $extra
     */
    private function __construct(
        private readonly ApiErrorCode $errorCode,
        private readonly array $meta,
        string $message,
        array $headers,
        int $status,
        private readonly array $extra,
    ) {
        parent::__construct($status, $message, null, $headers);
    }

    /**
     * The message defaults to `lang/{locale}/api.php` under the code, in the
     * locale `SetApiLocale` chose. A `retry_after` in `$meta` also becomes the
     * `Retry-After` header.
     *
     * Keys in `$extra` join the body next to `message`, `code` and `meta`, for an
     * error that must carry more, such as the current resource of a 409. They never
     * replace those three.
     *
     * @param  array<string, mixed>  $meta
     * @param  array<string, string>  $headers
     * @param  array<string, mixed>  $extra
     */
    public static function of(ApiErrorCode $code, array $meta = [], ?string $message = null, array $headers = [], ?int $status = null, array $extra = []): self
    {
        if (isset($meta['retry_after']) && ! isset($headers['Retry-After'])) {
            $headers['Retry-After'] = (string) (int) $meta['retry_after'];
        }

        return new self($code, $meta, $message ?? self::defaultMessage($code), $headers, $status ?? $code->status(), $extra);
    }

    public function errorCode(): ApiErrorCode
    {
        return $this->errorCode;
    }

    /** @return array<string, mixed> */
    public function meta(): array
    {
        return $this->meta;
    }

    /**
     * Laravel logs the exception only when this returns false. `HttpException`
     * is on the handler's ignore list, which `bootstrap/app.php` lifts for this
     * class alone, so a client error stays out of the log and a 5xx does not.
     * Maintenance is a 5xx by design and is not an incident, so it stays out too.
     */
    public function report(): bool
    {
        return $this->getStatusCode() < 500 || $this->errorCode === FoundationApiError::Maintenance;
    }

    public function render(): JsonResponse
    {
        return new JsonResponse([
            ...$this->extra,
            'message' => $this->getMessage(),
            'code' => $this->errorCode->value,
            'meta' => $this->meta === [] ? null : $this->meta,
        ], $this->getStatusCode(), $this->getHeaders());
    }

    private static function defaultMessage(ApiErrorCode $code): string
    {
        $key = 'api.'.$code->value;

        return Lang::has($key) ? Lang::get($key) : $code->value;
    }
}
