<?php

declare(strict_types=1);

use App\Models\Customer;
use App\Support\Api\OpaqueTokenId;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

it('revokes every token on logout-all', function (): void {
    $customer = Customer::factory()->create();
    customerToken($customer, 'Tablet');
    $headers = customerHeaders($customer, 'Phone');

    postJson('/api/v1/customer/auth/logout-all', [], $headers)->assertNoContent();

    expect($customer->tokens()->count())->toBe(0);

    forgetAuthGuards();
    getJson('/api/v1/customer/auth/tokens', $headers)->assertUnauthorized();
});

it('leaves other customers tokens alone on logout-all', function (): void {
    $customer = Customer::factory()->create();
    $other = Customer::factory()->create();
    customerToken($other);

    postJson('/api/v1/customer/auth/logout-all', [], customerHeaders($customer))->assertNoContent();

    expect($other->tokens()->count())->toBe(1);
});

it('lists the callers tokens and marks the current one', function (): void {
    $customer = Customer::factory()->create();
    customerToken($customer, 'iPhone');
    $headers = customerHeaders($customer, 'Pixel');
    customerToken(Customer::factory()->create(), 'Someone else');

    $data = getJson('/api/v1/customer/auth/tokens', $headers)
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->json('data');

    $byName = collect($data)->keyBy('name');

    expect($byName['Pixel']['current'])->toBeTrue()
        ->and($byName['iPhone']['current'])->toBeFalse()
        ->and($byName['Pixel']['id'])->toMatch('/^[a-f0-9]{32}$/')
        ->and($byName['Pixel'])->not->toHaveKey('token')
        ->and($byName['Pixel'])->not->toHaveKey('abilities');
});

it('does not expose the numeric token id', function (): void {
    $customer = Customer::factory()->create();
    $headers = customerHeaders($customer);
    $row = $customer->tokens()->sole();

    $id = getJson('/api/v1/customer/auth/tokens', $headers)->json('data.0.id');

    expect($id)->not->toBe((string) $row->getKey())
        ->and($id)->toBe(OpaqueTokenId::for($row));
});

it('revokes one token by its opaque id', function (): void {
    $customer = Customer::factory()->create();
    $phone = customerHeaders($customer, 'Phone');
    $tabletPlain = customerToken($customer, 'Tablet');

    $id = collect(getJson('/api/v1/customer/auth/tokens', $phone)->json('data'))->firstWhere('name', 'Tablet')['id'];

    deleteJson("/api/v1/customer/auth/tokens/{$id}", [], $phone)->assertNoContent();

    expect($customer->tokens()->pluck('name')->all())->toBe(['Phone']);

    forgetAuthGuards();
    getJson('/api/v1/customer/auth/tokens', ['Authorization' => 'Bearer '.$tabletPlain])->assertUnauthorized();
});

it('can revoke the token it is using', function (): void {
    $customer = Customer::factory()->create();
    $headers = customerHeaders($customer);
    $id = getJson('/api/v1/customer/auth/tokens', $headers)->json('data.0.id');

    deleteJson("/api/v1/customer/auth/tokens/{$id}", [], $headers)->assertNoContent();

    forgetAuthGuards();
    getJson('/api/v1/customer/auth/tokens', $headers)->assertUnauthorized();
});

it('cannot revoke another customers token', function (): void {
    $customer = Customer::factory()->create();
    $victim = Customer::factory()->create();
    $victimToken = $victim->createToken('Victim phone', ['customer']);

    deleteJson('/api/v1/customer/auth/tokens/'.OpaqueTokenId::for($victimToken->accessToken), [], customerHeaders($customer))
        ->assertNotFound();

    expect($victim->tokens()->count())->toBe(1);
});

it('answers 404 for an id that matches nothing', function (): void {
    $customer = Customer::factory()->create();

    deleteJson('/api/v1/customer/auth/tokens/not-a-real-id', [], customerHeaders($customer))->assertNotFound();
    deleteJson('/api/v1/customer/auth/tokens/'.str_repeat('0', 32), [], customerHeaders($customer))->assertNotFound();
});
