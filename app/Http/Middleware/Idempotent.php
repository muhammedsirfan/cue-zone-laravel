<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\FoundationApiError;
use App\Support\Api\ApiException;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Route;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use LogicException;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Makes a retried unsafe POST return the first result instead of doing the work
 * twice: a phone that loses signal after sending cannot tell whether the server
 * got the request, and retrying blindly would register a second device or send a
 * second message.
 *
 * Only successful (2xx) responses are stored. Storing a 422 would make a client
 * that fixes its body and retries with the same key hit a confusing 409, and
 * storing a 500 would replay a transient failure for 24 hours.
 *
 * Runs after authentication: the key is scoped to the caller, so a route without
 * a user throws a `LogicException` instead of sharing one namespace.
 *
 * Options, as middleware parameters: `required` answers 428 without a key, and
 * `except=<field>|<field>` leaves top-level, non-semantic fields (a nonce, a
 * client timestamp) out of the fingerprint (`idempotent:required,except=nonce`),
 * so a retry with a fresh value still replays. A name with a dot is refused.
 *
 * The cache lock serialises two identical requests that arrive together, so both
 * cannot pass the "not seen yet" check.
 */
final class Idempotent
{
    public const string HEADER = 'Idempotency-Key';

    private const int MAX_KEY_LENGTH = 255;

    public function handle(Request $request, Closure $next, string ...$options): SymfonyResponse
    {
        ['required' => $required, 'except' => $except] = $this->options($options);

        $user = $request->user();

        if (! $user instanceof Model) {
            throw new LogicException('The idempotent middleware must run after authentication.');
        }

        $key = $this->key($request);

        if ($key === null) {
            if ($required) {
                throw ApiException::of(FoundationApiError::IdempotencyKeyRequired);
            }

            return $next($request);
        }

        $cacheKey = 'idempotency:'.hash('sha256', $this->scope($request, $user).'|'.$key);
        $fingerprint = $this->fingerprint($request, $except);

        $lock = Cache::lock($cacheKey.':lock', 30);

        try {
            $lock->block(10);
        } catch (LockTimeoutException) {
            throw ApiException::of(FoundationApiError::IdempotencyInProgress, ['retry_after' => 1]);
        }

        try {
            $stored = Cache::get($cacheKey);

            if (is_array($stored)) {
                if (! hash_equals((string) $stored['fingerprint'], $fingerprint)) {
                    throw ApiException::of(FoundationApiError::IdempotencyConflict);
                }

                return $this->replay($stored);
            }

            $response = $next($request);

            if ($response->isSuccessful()) {
                Cache::put($cacheKey, [
                    'fingerprint' => $fingerprint,
                    'status' => $response->getStatusCode(),
                    'content' => (string) $response->getContent(),
                    'content_type' => (string) $response->headers->get('Content-Type', 'application/json'),
                ], now()->addHours(24));
            }

            return $response;
        } finally {
            $lock->release();
        }
    }

    /**
     * @param  list<string>  $options
     * @return array{required: bool, except: list<string>}
     */
    private function options(array $options): array
    {
        $required = false;
        $except = [];

        foreach ($options as $option) {
            if ($option === 'required') {
                $required = true;
            } elseif (str_starts_with($option, 'except=')) {
                $names = array_values(array_filter(explode('|', mb_substr($option, 7))));

                foreach ($names as $name) {
                    if (str_contains($name, '.')) {
                        throw new InvalidArgumentException("Idempotent except name [{$name}] must be a top-level field.");
                    }
                }

                $except = [...$except, ...$names];
            } else {
                throw new InvalidArgumentException("Unknown idempotent option [{$option}].");
            }
        }

        return ['required' => $required, 'except' => $except];
    }

    /**
     * @throws ValidationException
     */
    private function key(Request $request): ?string
    {
        $value = $request->header(self::HEADER);

        if (! is_string($value) || mb_trim($value) === '') {
            return null;
        }

        $value = mb_trim($value);

        if (mb_strlen($value) > self::MAX_KEY_LENGTH) {
            throw ValidationException::withMessages([
                self::HEADER => 'The '.self::HEADER.' header may not be longer than '.self::MAX_KEY_LENGTH.' characters.',
            ]);
        }

        return $value;
    }

    /**
     * Who is asking, which endpoint and which record, so one key cannot replay
     * another record's answer. The record matters for a bodiless action such as
     * `jobs/{job}/accept`, which sends the same body for every job.
     */
    private function scope(Request $request, Model $user): string
    {
        $owner = $user->getMorphClass().':'.$user->getKey();
        $route = $request->route();

        $parameters = [];

        if ($route instanceof Route) {
            foreach ($route->parameters() as $name => $value) {
                $parameters[$name] = match (true) {
                    $value instanceof Model => $value->getRouteKey(),
                    is_scalar($value) => $value,
                    default => json_encode($value),
                };
            }

            ksort($parameters);
        }

        $endpoint = $route instanceof Route && $route->getName() !== null
            ? $route->getName()
            : $request->method().' '.$request->path();

        $parameters = implode('&', array_map(
            static fn (string $name, mixed $value): string => $name.'='.mb_strtolower((string) $value),
            array_keys($parameters),
            $parameters,
        ));

        return $owner.'|'.$endpoint.'|'.$parameters;
    }

    /**
     * What makes two requests "the same": the method, the path and the payload in
     * a canonical form. A JSON body is compared decoded with its keys sorted, so
     * a client that re-serialises it in another order still replays. Files are
     * compared by content, never by the multipart boundary, which changes on
     * every retry. Fields named in `$except` are left out of both.
     *
     * @param  list<string>  $except
     */
    private function fingerprint(Request $request, array $except): string
    {
        $body = $request->post();

        if ($request->isJson()) {
            // A body that is not a JSON object keeps its raw bytes, so two different malformed bodies never match.
            $decoded = json_decode($request->getContent(), true);
            $body = is_array($decoded) ? $decoded : ['raw' => $request->getContent()];
        }

        $payload = [
            'body' => $this->sortKeys(Arr::except($body, $except)),
            'files' => $this->sortKeys($this->fileHashes(Arr::except($request->allFiles(), $except))),
        ];

        return hash('sha256', $request->method().'|'.$request->path().'|'.json_encode($payload));
    }

    /**
     * @param  array<array-key, mixed>  $value
     * @return array<array-key, mixed>
     */
    private function sortKeys(array $value): array
    {
        if (! array_is_list($value)) {
            ksort($value);
        }

        return array_map(
            fn (mixed $item): mixed => is_array($item) ? $this->sortKeys($item) : $item,
            $value,
        );
    }

    /**
     * @param  array<array-key, mixed>  $files
     * @return array<array-key, mixed>
     */
    private function fileHashes(array $files): array
    {
        return array_map(
            fn (mixed $file): mixed => match (true) {
                $file instanceof UploadedFile => $file->isValid()
                    ? (string) sha1_file($file->getPathname())
                    : 'invalid:'.$file->getError(),
                is_array($file) => $this->fileHashes($file),
                default => null,
            },
            $files,
        );
    }

    /** @param  array<string, mixed>  $stored */
    private function replay(array $stored): Response
    {
        return new Response((string) $stored['content'], (int) $stored['status'], [
            'Content-Type' => (string) $stored['content_type'],
            'Idempotent-Replayed' => 'true',
        ]);
    }
}
