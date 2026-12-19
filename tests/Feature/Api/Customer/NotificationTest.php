<?php

declare(strict_types=1);

use App\Models\Customer;
use App\Models\User;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;

it('requires a customer token', function (): void {
    getJson('/api/v1/customer/notifications')->assertUnauthorized();

    $user = User::factory()->create();
    getJson('/api/v1/customer/notifications', ['Authorization' => 'Bearer '.$user->createToken('staff')->plainTextToken])
        ->assertUnauthorized();
});

it('lists only the callers notifications', function (): void {
    $customer = Customer::factory()->create();
    customerNotification($customer);
    customerNotification(Customer::factory()->create());

    getJson('/api/v1/customer/notifications', customerHeaders($customer))
        ->assertOk()
        ->assertJsonCount(1, 'data');
});

it('presents a notification without internals', function (): void {
    $customer = Customer::factory()->create();
    $notification = customerNotification($customer, ['data' => ['title' => 'Sale', 'body' => 'Today']]);

    $item = getJson('/api/v1/customer/notifications', customerHeaders($customer))->json('data.0');

    expect($item['id'])->toBe($notification->id)
        ->and($item['data'])->toBe(['title' => 'Sale', 'body' => 'Today'])
        ->and($item['read_at'])->toBeNull()
        ->and(array_keys($item))->toBe(['id', 'type', 'data', 'read_at', 'created_at']);
});

it('paginates newest first with the length-aware shape', function (): void {
    $customer = Customer::factory()->create();

    foreach (range(1, 25) as $i) {
        customerNotification($customer, ['data' => ['title' => "n{$i}"], 'created_at' => now()->subMinutes(30 - $i)]);
    }

    getJson('/api/v1/customer/notifications?per_page=10', customerHeaders($customer))
        ->assertOk()
        ->assertJsonCount(10, 'data')
        ->assertJsonPath('meta.total', 25)
        ->assertJsonPath('meta.per_page', 10)
        ->assertJsonPath('meta.last_page', 3)
        ->assertJsonPath('data.0.data.title', 'n25')
        ->assertJsonStructure([
            'data' => ['*' => ['id', 'type', 'data', 'read_at', 'created_at']],
            'links' => ['first', 'last', 'prev', 'next'],
            'meta' => ['current_page', 'total', 'per_page', 'last_page'],
        ]);
});

it('defaults to fifteen a page', function (): void {
    $customer = Customer::factory()->create();

    foreach (range(1, 20) as $ignored) {
        customerNotification($customer);
    }

    getJson('/api/v1/customer/notifications', customerHeaders($customer))
        ->assertOk()
        ->assertJsonCount(15, 'data')
        ->assertJsonPath('meta.per_page', 15);
});

it('refuses a page size outside 1 to 50 or that is not a number', function (string $perPage): void {
    $customer = Customer::factory()->create();

    getJson('/api/v1/customer/notifications?per_page='.$perPage, customerHeaders($customer))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('per_page');
})->with(['0', '51', '1000', '-1', 'abc']);

it('filters to unread', function (): void {
    $customer = Customer::factory()->create();
    customerNotification($customer);
    customerNotification($customer);
    customerNotification($customer);
    customerNotification($customer, ['read_at' => now()]);
    customerNotification($customer, ['read_at' => now()]);
    $headers = customerHeaders($customer);

    getJson('/api/v1/customer/notifications?filter[unread]=1', $headers)->assertOk()->assertJsonCount(3, 'data');
    getJson('/api/v1/customer/notifications?filter[unread]=0', $headers)->assertOk()->assertJsonCount(5, 'data');
});

it('refuses a filter value that is not a boolean or a filter that is not an array', function (): void {
    $customer = Customer::factory()->create();
    $headers = customerHeaders($customer);

    getJson('/api/v1/customer/notifications?filter[unread]=abc', $headers)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('filter.unread');

    getJson('/api/v1/customer/notifications?filter=abc', $headers)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('filter');
});

it('marks one notification read', function (): void {
    $customer = Customer::factory()->create();
    $notification = customerNotification($customer);

    patchJson("/api/v1/customer/notifications/{$notification->id}/read", [], customerHeaders($customer))->assertNoContent();

    expect($notification->fresh()->read_at)->not->toBeNull();
});

it('cannot read, delete or even find another customers notification', function (): void {
    $customer = Customer::factory()->create();
    $foreign = customerNotification(Customer::factory()->create());
    $headers = customerHeaders($customer);

    patchJson("/api/v1/customer/notifications/{$foreign->id}/read", [], $headers)->assertNotFound();
    deleteJson("/api/v1/customer/notifications/{$foreign->id}", [], $headers)->assertNotFound();

    expect($foreign->fresh()->read_at)->toBeNull()
        ->and($foreign->fresh())->not->toBeNull();
});

it('answers 404 for an id that is not a uuid', function (): void {
    $customer = Customer::factory()->create();

    patchJson('/api/v1/customer/notifications/not-a-uuid/read', [], customerHeaders($customer))->assertNotFound();
    deleteJson('/api/v1/customer/notifications/0', [], customerHeaders($customer))->assertNotFound();
});

it('marks every notification of the caller read and nobody elses', function (): void {
    $customer = Customer::factory()->create();
    $other = Customer::factory()->create();
    customerNotification($customer);
    customerNotification($customer);
    $foreign = customerNotification($other);

    postJson('/api/v1/customer/notifications/read-all', [], customerHeaders($customer))->assertNoContent();

    expect($customer->unreadNotifications()->count())->toBe(0)
        ->and($foreign->fresh()->read_at)->toBeNull();
});

it('deletes one of the callers notifications', function (): void {
    $customer = Customer::factory()->create();
    $mine = customerNotification($customer);
    $kept = customerNotification($customer);

    deleteJson("/api/v1/customer/notifications/{$mine->id}", [], customerHeaders($customer))->assertNoContent();

    expect($customer->notifications()->pluck('id')->all())->toBe([$kept->id]);
});
