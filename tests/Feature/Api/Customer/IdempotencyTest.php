<?php

declare(strict_types=1);

use App\Http\Middleware\Idempotent;
use App\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;

use function Pest\Laravel\post;
use function Pest\Laravel\postJson;

const IDEMPOTENT_PROBE = '/api/v1/_probe/create';

beforeEach(function (): void {
    $this->calls = new ArrayObject(['create' => 0, 'record' => 0, 'flaky' => 0, 'boom' => 0]);
    $calls = $this->calls;

    Route::middleware(['api', 'auth:sanctum', 'customer', 'idempotent'])
        ->post('api/v1/_probe/create', function (Request $request) use ($calls) {
            $calls['create']++;

            return response()->json(['data' => ['n' => $calls['create'], 'name' => $request->input('name')]], 201);
        })->name('probe.create');

    Route::middleware(['api', 'auth:sanctum', 'customer', 'idempotent'])
        ->post('api/v1/_probe/records/{record}', function (string $record) use ($calls) {
            $calls['record']++;

            return response()->json(['data' => ['n' => $calls['record'], 'record' => $record]], 201);
        })->name('probe.record');

    Route::middleware(['api', 'auth:sanctum', 'customer', 'idempotent'])
        ->post('api/v1/_probe/other', fn () => response()->json(['data' => ['ok' => true]], 201))
        ->name('probe.other');

    Route::middleware(['api', 'auth:sanctum', 'customer', 'idempotent'])
        ->post('api/v1/_probe/flaky', function (Request $request) use ($calls) {
            $calls['flaky']++;

            if ($request->input('name') === null) {
                return response()->json(['message' => 'The name field is required.'], 422);
            }

            return response()->json(['data' => ['ok' => true]], 201);
        })->name('probe.flaky');

    Route::middleware(['api', 'auth:sanctum', 'customer', 'idempotent:required'])
        ->post('api/v1/_probe/required', function () use ($calls) {
            $calls['required'] = ($calls['required'] ?? 0) + 1;

            return response()->json(['data' => ['n' => $calls['required']]], 201);
        })->name('probe.required');

    Route::middleware(['api', 'auth:sanctum', 'customer', 'idempotent:except=captcha_token|nonce'])
        ->post('api/v1/_probe/except', function () use ($calls) {
            $calls['except'] = ($calls['except'] ?? 0) + 1;

            return response()->json(['data' => ['n' => $calls['except']]], 201);
        })->name('probe.except');

    Route::middleware(['api', 'auth:sanctum', 'customer', 'idempotent:bogus'])
        ->post('api/v1/_probe/bogus', fn () => response()->json([], 201))
        ->name('probe.bogus');

    Route::middleware(['api', 'auth:sanctum', 'customer', 'idempotent'])
        ->post('api/v1/_probe/nested', function (Request $request) use ($calls) {
            $calls['nested'] = ($calls['nested'] ?? 0) + 1;

            if ($calls['nested'] === 1) {
                $calls['inner'] = $this->postJson('/api/v1/_probe/nested', $request->all(), [
                    'Authorization' => (string) $request->header('Authorization'),
                    'Idempotency-Key' => (string) $request->header('Idempotency-Key'),
                ]);
            }

            return response()->json(['data' => ['ok' => true]], 201);
        })->name('probe.nested');

    Route::middleware(['api', 'auth:sanctum', 'customer', 'idempotent'])
        ->post('api/v1/_probe/boom', function () use ($calls) {
            if ($calls['boom']++ === 0) {
                throw new RuntimeException('boom');
            }

            return response()->json(['data' => ['ok' => true]], 201);
        })->name('probe.boom');
});

/**
 * @return array<string, string>
 */
function withIdempotencyKey(Customer $customer, string $key): array
{
    return [...customerHeaders($customer), 'Idempotency-Key' => $key];
}

it('runs the handler every time when no key is sent', function (): void {
    $headers = customerHeaders(Customer::factory()->create());

    postJson(IDEMPOTENT_PROBE, ['name' => 'a'], $headers)->assertCreated();
    postJson(IDEMPOTENT_PROBE, ['name' => 'a'], $headers)->assertCreated();

    expect($this->calls['create'])->toBe(2);
});

it('treats a blank key as no key', function (): void {
    $headers = [...customerHeaders(Customer::factory()->create()), 'Idempotency-Key' => ''];

    postJson(IDEMPOTENT_PROBE, ['name' => 'a'], $headers)->assertCreated();
    postJson(IDEMPOTENT_PROBE, ['name' => 'a'], $headers)->assertCreated();

    expect($this->calls['create'])->toBe(2);
});

it('replays the first response for the same key and body without running the handler again', function (): void {
    $headers = withIdempotencyKey(Customer::factory()->create(), 'key-1');

    $first = postJson(IDEMPOTENT_PROBE, ['name' => 'a'], $headers)->assertCreated();
    $second = postJson(IDEMPOTENT_PROBE, ['name' => 'a'], $headers)
        ->assertCreated()
        ->assertHeader('Idempotent-Replayed', 'true');

    expect($second->json())->toBe($first->json())
        ->and($this->calls['create'])->toBe(1);
});

it('answers 409 when the key is reused with a different body', function (): void {
    $headers = withIdempotencyKey(Customer::factory()->create(), 'key-1');

    postJson(IDEMPOTENT_PROBE, ['name' => 'a'], $headers)->assertCreated();

    postJson(IDEMPOTENT_PROBE, ['name' => 'b'], $headers)
        ->assertStatus(409)
        ->assertJsonPath('code', 'idempotency_conflict')
        ->assertJsonPath('message', 'Idempotency key reused with a different request.')
        ->assertJsonStructure(['message', 'code', 'meta', 'request_id']);

    expect($this->calls['create'])->toBe(1);
});

it('scopes a key to the customer', function (): void {
    $key = 'shared-key';
    $first = Customer::factory()->create();
    $second = Customer::factory()->create();

    postJson(IDEMPOTENT_PROBE, ['name' => 'a'], withIdempotencyKey($first, $key))->assertCreated();

    forgetAuthGuards();
    postJson(IDEMPOTENT_PROBE, ['name' => 'a'], withIdempotencyKey($second, $key))
        ->assertCreated()
        ->assertHeaderMissing('Idempotent-Replayed');

    expect($this->calls['create'])->toBe(2);
});

it('scopes a key to the route', function (): void {
    $headers = withIdempotencyKey(Customer::factory()->create(), 'key-1');

    postJson(IDEMPOTENT_PROBE, ['name' => 'a'], $headers)->assertCreated();
    postJson('/api/v1/_probe/other', ['name' => 'a'], $headers)
        ->assertCreated()
        ->assertHeaderMissing('Idempotent-Replayed');
});

it('runs a write again when the same key targets another record', function (): void {
    $headers = withIdempotencyKey(Customer::factory()->create(), 'key-1');

    postJson('/api/v1/_probe/records/1', ['name' => 'a'], $headers)
        ->assertCreated()
        ->assertJsonPath('data.record', '1');

    postJson('/api/v1/_probe/records/2', ['name' => 'a'], $headers)
        ->assertCreated()
        ->assertHeaderMissing('Idempotent-Replayed')
        ->assertJsonPath('data.record', '2');

    expect($this->calls['record'])->toBe(2);
});

it('replays a JSON body whose keys are reordered', function (): void {
    $headers = withIdempotencyKey(Customer::factory()->create(), 'key-1');

    postJson(IDEMPOTENT_PROBE, ['name' => 'a', 'nested' => ['b' => 2, 'a' => 1]], $headers)->assertCreated();

    postJson(IDEMPOTENT_PROBE, ['nested' => ['a' => 1, 'b' => 2], 'name' => 'a'], $headers)
        ->assertCreated()
        ->assertHeader('Idempotent-Replayed', 'true');

    expect($this->calls['create'])->toBe(1);
});

it('refuses the same key with a different uploaded file', function (): void {
    $headers = [...withIdempotencyKey(Customer::factory()->create(), 'key-1'), 'Accept' => 'application/json'];

    post(IDEMPOTENT_PROBE, ['name' => 'a', 'attachment' => UploadedFile::fake()->createWithContent('a.txt', 'alpha')], $headers)
        ->assertCreated();

    post(IDEMPOTENT_PROBE, ['name' => 'a', 'attachment' => UploadedFile::fake()->createWithContent('a.txt', 'beta')], $headers)
        ->assertStatus(409)
        ->assertJsonPath('code', 'idempotency_conflict')
        ->assertJsonPath('message', 'Idempotency key reused with a different request.')
        ->assertJsonStructure(['message', 'code', 'meta', 'request_id']);

    expect($this->calls['create'])->toBe(1);
});

it('treats a different key as a new request', function (): void {
    $customer = Customer::factory()->create();

    postJson(IDEMPOTENT_PROBE, ['name' => 'a'], withIdempotencyKey($customer, 'key-1'))->assertCreated();
    postJson(IDEMPOTENT_PROBE, ['name' => 'a'], withIdempotencyKey($customer, 'key-2'))->assertCreated();

    expect($this->calls['create'])->toBe(2);
});

it('accepts a 255 character key and refuses a 256 character one', function (): void {
    $customer = Customer::factory()->create();

    postJson(IDEMPOTENT_PROBE, ['name' => 'a'], withIdempotencyKey($customer, Str::random(255)))->assertCreated();

    postJson(IDEMPOTENT_PROBE, ['name' => 'a'], withIdempotencyKey($customer, Str::random(256)))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('Idempotency-Key');

    expect($this->calls['create'])->toBe(1);
});

it('does not store a validation failure, so a corrected retry with the same key runs', function (): void {
    $headers = withIdempotencyKey(Customer::factory()->create(), 'key-1');

    postJson('/api/v1/_probe/flaky', [], $headers)->assertUnprocessable();
    postJson('/api/v1/_probe/flaky', ['name' => 'fixed'], $headers)
        ->assertCreated()
        ->assertHeaderMissing('Idempotent-Replayed');

    expect($this->calls['flaky'])->toBe(2);
});

it('does not store a server error, so the retry runs', function (): void {
    $headers = withIdempotencyKey(Customer::factory()->create(), 'key-1');

    postJson('/api/v1/_probe/boom', [], $headers)->assertStatus(500);
    postJson('/api/v1/_probe/boom', [], $headers)
        ->assertCreated()
        ->assertHeaderMissing('Idempotent-Replayed');

    expect($this->calls['boom'])->toBe(2);
});

it('forgets a key after 24 hours', function (): void {
    $headers = withIdempotencyKey(Customer::factory()->create(), 'key-1');

    postJson(IDEMPOTENT_PROBE, ['name' => 'a'], $headers)->assertCreated();

    $this->travel(25)->hours();

    postJson(IDEMPOTENT_PROBE, ['name' => 'a'], $headers)
        ->assertCreated()
        ->assertHeaderMissing('Idempotent-Replayed');

    expect($this->calls['create'])->toBe(2);
});

it('refuses the same key with a different malformed JSON body', function (): void {
    $headers = [...withIdempotencyKey(Customer::factory()->create(), 'key-1'), 'Content-Type' => 'application/json', 'Accept' => 'application/json'];

    $this->call('POST', IDEMPOTENT_PROBE, server: $this->transformHeadersToServerVars($headers), content: '{"name": "a"')->assertCreated();

    $this->call('POST', IDEMPOTENT_PROBE, server: $this->transformHeadersToServerVars($headers), content: '{"name": "b"')
        ->assertStatus(409);

    expect($this->calls['create'])->toBe(1);
});

it('refuses a missing key with 428 when the route requires one', function (): void {
    $headers = customerHeaders(Customer::factory()->create());

    postJson('/api/v1/_probe/required', ['name' => 'a'], $headers)
        ->assertStatus(428)
        ->assertJsonPath('code', 'idempotency_key_required')
        ->assertJsonStructure(['message', 'code', 'meta', 'request_id']);

    postJson('/api/v1/_probe/required', ['name' => 'a'], [...$headers, 'Idempotency-Key' => '  '])->assertStatus(428);

    expect($this->calls['required'] ?? 0)->toBe(0);
});

it('runs a required route and replays it when a key is sent', function (): void {
    $headers = withIdempotencyKey(Customer::factory()->create(), 'key-1');

    postJson('/api/v1/_probe/required', ['name' => 'a'], $headers)->assertCreated();
    postJson('/api/v1/_probe/required', ['name' => 'a'], $headers)->assertCreated()->assertHeader('Idempotent-Replayed', 'true');

    expect($this->calls['required'])->toBe(1);
});

it('leaves the excepted fields out of the fingerprint', function (): void {
    $headers = withIdempotencyKey(Customer::factory()->create(), 'key-1');

    postJson('/api/v1/_probe/except', ['name' => 'a', 'captcha_token' => 'one', 'nonce' => 'x'], $headers)->assertCreated();
    postJson('/api/v1/_probe/except', ['name' => 'a', 'captcha_token' => 'two', 'nonce' => 'y'], $headers)
        ->assertCreated()
        ->assertHeader('Idempotent-Replayed', 'true');
    postJson('/api/v1/_probe/except', ['name' => 'b', 'captcha_token' => 'two'], $headers)
        ->assertStatus(409)
        ->assertJsonPath('code', 'idempotency_conflict');

    expect($this->calls['except'])->toBe(1);
});

it('rejects an unknown option', function (): void {
    $this->withoutExceptionHandling();

    expect(fn () => postJson('/api/v1/_probe/bogus', [], customerHeaders(Customer::factory()->create())))
        ->toThrow(InvalidArgumentException::class, 'bogus');
});

it('rejects an except name with a dot', function (): void {
    $this->withoutExceptionHandling();

    Route::middleware(['api', 'auth:sanctum', 'customer', 'idempotent:except=meta.nonce'])
        ->post('api/v1/_probe/dotted', fn () => response()->json([], 201));

    expect(fn () => postJson('/api/v1/_probe/dotted', [], customerHeaders(Customer::factory()->create())))
        ->toThrow(InvalidArgumentException::class, 'meta.nonce');
});

it('refuses to run without an authenticated user', function (): void {
    $this->withoutExceptionHandling();

    Route::middleware(['api', 'idempotent'])->post('api/v1/_probe/anonymous', fn () => response()->json([], 201));

    expect(fn () => postJson('/api/v1/_probe/anonymous', [], [Idempotent::HEADER => 'key-1']))
        ->toThrow(LogicException::class, 'authentication');
});

it('answers 409 idempotency_in_progress when the same key is still running', function (): void {
    Sleep::fake(syncWithCarbon: true);

    $headers = withIdempotencyKey(Customer::factory()->create(), 'key-1');

    postJson('/api/v1/_probe/nested', ['name' => 'a'], $headers)->assertCreated();

    $this->calls['inner']
        ->assertStatus(409)
        ->assertJsonPath('code', 'idempotency_in_progress')
        ->assertJsonPath('meta.retry_after', 1)
        ->assertHeader('Retry-After', '1');
});
