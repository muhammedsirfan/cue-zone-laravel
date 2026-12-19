<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Str;

use function Pest\Laravel\get;
use function Pest\Laravel\getJson;

it('echoes a valid X-Request-Id and puts it in the error body', function (): void {
    $id = (string) Str::uuid();

    getJson('/api/v1/user', ['X-Request-Id' => $id])
        ->assertUnauthorized()
        ->assertHeader('X-Request-Id', $id)
        ->assertJsonPath('request_id', $id);
});

it('accepts a ULID', function (): void {
    $id = (string) Str::ulid();

    getJson('/api/v1/user', ['X-Request-Id' => $id])->assertHeader('X-Request-Id', $id);
});

it('replaces an id that is neither a UUID nor a ULID', function (): void {
    $hostile = "not-an-id\r\nX-Injected: 1";

    $generated = getJson('/api/v1/user', ['X-Request-Id' => $hostile])->headers->get('X-Request-Id');

    expect(Str::isUuid((string) $generated))->toBeTrue()
        ->and($generated)->not->toBe($hostile);
});

it('generates an id when none is sent', function (): void {
    $generated = getJson('/api/v1/user')->headers->get('X-Request-Id');

    expect(Str::isUuid((string) $generated))->toBeTrue();
});

it('gives an unknown api path an id too', function (): void {
    getJson('/api/v1/does-not-exist')
        ->assertNotFound()
        ->assertHeader('X-Request-Id');
});

it('echoes the id on successful responses', function (): void {
    $user = User::factory()->create();

    getJson('/api/v1/user', ['Authorization' => 'Bearer '.$user->createToken('t')->plainTextToken])
        ->assertOk()
        ->assertHeader('X-Request-Id');
});

it('leaves browser routes alone', function (): void {
    get('/up')->assertHeaderMissing('X-Request-Id');
});
