<?php

declare(strict_types=1);

use App\Contracts\ApiErrorCode;
use App\Enums\FoundationApiError;
use App\Models\Customer;
use App\Models\User;
use App\Support\Api\ApiException;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\HttpException;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

enum UntranslatedApiError: string implements ApiErrorCode
{
    case Untranslated = 'untranslated_probe';

    public function status(): int
    {
        return 400;
    }
}

it('falls back to the code value when a code has no translation', function (): void {
    expect(ApiException::of(UntranslatedApiError::Untranslated)->getMessage())->toBe('untranslated_probe');
});

beforeEach(function (): void {
    Route::middleware('api')->get('api/v1/_probe/missing-model', fn () => Customer::query()->findOrFail(0));
});

it('adds request_id to a 401 and keeps the message', function (): void {
    getJson('/api/v1/user')
        ->assertUnauthorized()
        ->assertJsonPath('message', 'Unauthenticated.')
        ->assertJsonStructure(['message', 'request_id']);
});

it('adds request_id to a validation error and keeps message and errors', function (): void {
    $user = User::factory()->create();

    postJson('/api/v1/devices', ['device_id' => ''], ['Authorization' => 'Bearer '.$user->createToken('t')->plainTextToken])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['device_id'])
        ->assertJsonStructure(['message', 'errors', 'request_id']);
});

it('hides the model class in a 404 when debug is off', function (): void {
    config(['app.debug' => false]);

    getJson('/api/v1/_probe/missing-model')
        ->assertNotFound()
        ->assertJsonPath('message', 'Not found.')
        ->assertJsonMissingPath('exception')
        ->assertJsonStructure(['message', 'request_id']);
});

it('hides route detail for an unknown path when debug is off', function (): void {
    config(['app.debug' => false]);

    getJson('/api/v1/nope')->assertNotFound()->assertJsonPath('message', 'Not found.');
});

it('keeps the detail while debugging', function (): void {
    config(['app.debug' => true]);

    $message = getJson('/api/v1/_probe/missing-model')->assertNotFound()->json('message');

    expect($message)->toContain('No query results');
});

describe('framework errors', function (): void {
    beforeEach(function (): void {
        config(['app.debug' => false]);

        Route::middleware('api')->get('api/v1/_probe/forbidden', fn () => Gate::authorize('never'));
        Route::middleware('api')->get('api/v1/_probe/abort-forbidden', fn () => abort(403, 'Custom reason.'));
        Route::middleware('api')->get('api/v1/_probe/expired', fn (): never => throw new TokenMismatchException);
        Route::middleware('api')->get('api/v1/_probe/boom', fn (): never => throw new RuntimeException('secret detail'));
        Route::middleware('api')->get('api/v1/_probe/own-code', fn (): never => throw new class extends HttpException
        {
            public function __construct()
            {
                parent::__construct(400);
            }

            public function render(): JsonResponse
            {
                return new JsonResponse(['message' => 'Mine.', 'code' => 'custom_code'], 400);
            }
        });
        Route::middleware('api')->get('api/v1/_probe/teapot', fn () => abort(418));
        Route::middleware('api')->get('api/v1/_probe/conflict', fn () => abort(409));
        RateLimiter::for('probe-once', fn (Request $request): Limit => Limit::perMinute(1)->by('probe'));
        Route::middleware(['api', 'throttle:probe-once'])->get('api/v1/_probe/limited', fn (): array => ['ok' => true]);
    });

    it('codes and wraps every framework error', function (string $method, string $uri, int $status, string $code): void {
        $response = $this->json($method, $uri)->assertStatus($status);

        $response->assertJsonPath('code', $code)
            ->assertJsonStructure(['message', 'code', 'meta', 'request_id'])
            ->assertJsonPath('meta', null)
            ->assertJsonMissingPath('exception');

        expect($response->json('request_id'))->toBeString()->not->toBeEmpty()
            ->and($response->headers->get('X-Request-Id'))->toBe($response->json('request_id'));
    })->with([
        '401' => ['GET', '/api/v1/user', 401, 'unauthenticated'],
        '403 policy' => ['GET', '/api/v1/_probe/forbidden', 403, 'forbidden'],
        '403 abort' => ['GET', '/api/v1/_probe/abort-forbidden', 403, 'forbidden'],
        '404 model binding' => ['GET', '/api/v1/_probe/missing-model', 404, 'not_found'],
        '404 unknown path' => ['GET', '/api/v1/nope', 404, 'not_found'],
        '404 outside v1' => ['GET', '/api/whatever/else', 404, 'not_found'],
        '405' => ['DELETE', '/api/v1/_probe/missing-model', 405, 'method_not_allowed'],
        '409' => ['GET', '/api/v1/_probe/conflict', 409, 'conflict'],
        '419' => ['GET', '/api/v1/_probe/expired', 419, 'http_error'],
        '418 other 4xx' => ['GET', '/api/v1/_probe/teapot', 418, 'http_error'],
        '500' => ['GET', '/api/v1/_probe/boom', 500, 'server_error'],
    ]);

    it('does not list the supported methods in a 405', function (): void {
        $response = $this->json('DELETE', '/api/v1/_probe/missing-model')->assertStatus(405);

        expect($response->json('message'))->toBe(__('api.method_not_allowed'))
            ->and($response->json('message'))->not->toContain('Supported methods');
    });

    it('keeps errors on a 422 next to the code', function (): void {
        $user = User::factory()->create();

        postJson('/api/v1/devices', ['device_id' => ''], ['Authorization' => 'Bearer '.$user->createToken('t')->plainTextToken])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'validation_failed')
            ->assertJsonPath('meta', null)
            ->assertJsonValidationErrors(['device_id'])
            ->assertJsonStructure(['message', 'code', 'meta', 'errors', 'request_id']);
    });

    it('repeats Retry-After as meta.retry_after on a 429', function (): void {
        getJson('/api/v1/_probe/limited')->assertOk();

        $response = getJson('/api/v1/_probe/limited')
            ->assertStatus(429)
            ->assertJsonPath('code', 'too_many_requests')
            ->assertJsonStructure(['message', 'code', 'meta' => ['retry_after'], 'request_id']);

        expect($response->json('meta.retry_after'))->toBeInt()->toBe((int) $response->headers->get('Retry-After'));
    });

    it('keeps a code the body already has', function (): void {
        getJson('/api/v1/_probe/own-code')
            ->assertStatus(400)
            ->assertJsonPath('code', 'custom_code')
            ->assertJsonPath('message', 'Mine.')
            ->assertJsonStructure(['message', 'code', 'meta', 'request_id']);
    });

    it('does not leak the exception message of a 500', function (): void {
        getJson('/api/v1/_probe/boom')
            ->assertStatus(500)
            ->assertJsonMissingPath('trace')
            ->assertJsonMissingPath('file');

        expect(getJson('/api/v1/_probe/boom')->getContent())->not->toContain('secret detail');
    });

    it('does not code the browser surface', function (): void {
        Route::middleware('web')->get('_probe/web-missing', fn () => abort(404));

        $this->get('/_probe/web-missing')->assertNotFound();
        $this->getJson('/internal/nope')->assertNotFound()->assertJsonMissingPath('code');
    });
});

describe('ApiException', function (): void {
    beforeEach(function (): void {
        config(['app.debug' => false, 'mobile.locales' => ['en', 'ar'], 'app.fallback_locale' => 'en']);

        Route::middleware('api')->get('api/v1/_probe/coded', fn (): never => throw ApiException::of(FoundationApiError::Conflict, ['field' => 'name']));
        Route::middleware('api')->get('api/v1/_probe/coded-bare', fn (): never => throw ApiException::of(FoundationApiError::NotFound));
        Route::middleware('api')->get('api/v1/_probe/coded-retry', fn (): never => throw ApiException::of(FoundationApiError::TooManyRequests, ['retry_after' => 7]));
        Route::middleware('api')->get('api/v1/_probe/coded-custom', fn (): never => throw ApiException::of(FoundationApiError::HttpError, message: 'Teapot.', headers: ['X-Probe' => 'yes'], status: 418));
        Route::middleware('api')->get('api/v1/_probe/coded-500', fn (): never => throw ApiException::of(FoundationApiError::ServerError));
    });

    it('renders message, code, meta and request_id with the status of the code', function (): void {
        getJson('/api/v1/_probe/coded')
            ->assertStatus(409)
            ->assertExactJsonStructure(['message', 'code', 'meta' => ['field'], 'request_id'])
            ->assertJsonPath('code', 'conflict')
            ->assertJsonPath('meta.field', 'name')
            ->assertJsonPath('message', __('api.conflict'));
    });

    it('sends meta as null when it is empty', function (): void {
        getJson('/api/v1/_probe/coded-bare')->assertNotFound()->assertJsonPath('meta', null)->assertJsonPath('code', 'not_found');
    });

    it('takes Retry-After from meta.retry_after', function (): void {
        getJson('/api/v1/_probe/coded-retry')
            ->assertStatus(429)
            ->assertHeader('Retry-After', '7')
            ->assertJsonPath('meta.retry_after', 7);
    });

    it('accepts a message, a status and headers of its own', function (): void {
        getJson('/api/v1/_probe/coded-custom')
            ->assertStatus(418)
            ->assertHeader('X-Probe', 'yes')
            ->assertJsonPath('message', 'Teapot.')
            ->assertJsonPath('code', 'http_error');
    });

    it('words the message in the request locale', function (): void {
        getJson('/api/v1/_probe/coded-bare', ['Accept-Language' => 'ar'])
            ->assertNotFound()
            ->assertJsonPath('message', trans('api.not_found', locale: 'ar'));

        expect(trans('api.not_found', locale: 'ar'))->not->toBe(trans('api.not_found', locale: 'en'));
    });

    it('is not written to the log below 500', function (): void {
        Log::spy();

        getJson('/api/v1/_probe/coded')->assertStatus(409);

        Log::shouldNotHaveReceived('error');
    });

    it('is written to the log from 500 up', function (): void {
        Log::spy();

        getJson('/api/v1/_probe/coded-500')->assertStatus(500)->assertJsonPath('code', 'server_error');

        Log::shouldHaveReceived('error')->once();
    });

    it('still does not report an ordinary 404', function (): void {
        Log::spy();

        getJson('/api/v1/nope')->assertNotFound();

        Log::shouldNotHaveReceived('error');
    });
});
