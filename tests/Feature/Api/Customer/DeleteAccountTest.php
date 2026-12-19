<?php

declare(strict_types=1);

use App\Enums\ErasureRequestStatusEnum;
use App\Models\Customer;
use App\Models\CustomerDevice;
use App\Models\CustomerErasureRequest;
use App\Support\Audit\CommandSafeUrlResolver;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Facade;
use OwenIt\Auditing\Models\Audit;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

it('requires the password', function (): void {
    $customer = Customer::factory()->create();

    deleteJson('/api/v1/customer/me', [], customerHeaders($customer))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('password');

    deleteJson('/api/v1/customer/me', ['password' => 'wrong'], customerHeaders($customer))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('password');

    expect($customer->fresh()->isActive())->toBeTrue()
        ->and(CustomerErasureRequest::query()->count())->toBe(0);
});

it('disables the account, revokes every token and records a pending request', function (): void {
    $customer = Customer::factory()->create();
    customerToken($customer, 'Tablet');
    $headers = customerHeaders($customer, 'Phone');

    $response = deleteJson('/api/v1/customer/me', ['password' => 'password'], $headers)
        ->assertStatus(202)
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonStructure(['data' => ['status', 'requested_at']])
        ->assertJsonMissingPath('data.customer_id');

    $fresh = $customer->fresh();
    $request = CustomerErasureRequest::query()->sole();

    expect($fresh->status)->toBe(0)
        ->and($fresh->erased_at)->toBeNull()
        ->and($customer->tokens()->count())->toBe(0)
        ->and($request->customer_id)->toBe($customer->id)
        ->and($request->status)->toBe(ErasureRequestStatusEnum::Pending)
        ->and($request->processed_at)->toBeNull()
        ->and($response->json('data.requested_at'))->not->toBeNull();
});

it('only requests erasure: the data stays until the admin command runs', function (): void {
    $customer = Customer::factory()->create();
    CustomerDevice::factory()->create(['customer_id' => $customer->id]);
    customerNotification($customer);

    deleteJson('/api/v1/customer/me', ['password' => 'password'], customerHeaders($customer))->assertStatus(202);

    expect($customer->devices()->count())->toBe(1)
        ->and($customer->notifications()->count())->toBe(1)
        ->and($customer->fresh()->name)->toBe($customer->name);
});

it('stops the old token, the login and push delivery at once', function (): void {
    $customer = Customer::factory()->create();
    CustomerDevice::factory()->create(['customer_id' => $customer->id]);
    $headers = customerHeaders($customer);

    deleteJson('/api/v1/customer/me', ['password' => 'password'], $headers)->assertStatus(202);

    forgetAuthGuards();
    getJson('/api/v1/customer/me', $headers)->assertUnauthorized();

    postJson('/api/v1/customer/auth/login', ['email' => $customer->email, 'password' => 'password', 'device_name' => 'x'])
        ->assertUnprocessable();

    expect($customer->fresh()->routeNotificationForFcm())->toBe([]);
});

it('records the request in the security audit', function (): void {
    $customer = Customer::factory()->create();

    deleteJson('/api/v1/customer/me', ['password' => 'password'], customerHeaders($customer))->assertStatus(202);

    expect(Audit::query()->where('event', 'customer.erasure_requested')->where('auditable_id', $customer->id)->count())->toBe(1);
});

it('reads the password from the JSON body', function (): void {
    $customer = Customer::factory()->create();

    deleteJson('/api/v1/customer/me', ['password' => 'wrong'], customerHeaders($customer))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('password');

    deleteJson('/api/v1/customer/me', ['password' => 'password'], customerHeaders($customer))->assertStatus(202);
});

it('still accepts the deprecated password query parameter', function (): void {
    $customer = Customer::factory()->create();

    deleteJson('/api/v1/customer/me?password=wrong', [], customerHeaders($customer))->assertUnprocessable();
    deleteJson('/api/v1/customer/me?password=password', [], customerHeaders($customer))->assertStatus(202);
});

it('prefers the body password over the query parameter', function (): void {
    $customer = Customer::factory()->create();

    deleteJson('/api/v1/customer/me?password=password', ['password' => 'wrong'], customerHeaders($customer))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('password');

    deleteJson('/api/v1/customer/me?password=wrong', ['password' => 'password'], customerHeaders($customer))->assertStatus(202);
});

it('masks a query password in the url the audit trail stores', function (): void {
    app()->instance('request', Request::create('/api/v1/customer/me?Password=secret&CURRENT_PASSWORD=other&keep=1', 'DELETE'));
    Facade::clearResolvedInstance('request');

    $url = CommandSafeUrlResolver::requestUrl();

    expect($url)->not->toContain('secret')
        ->and($url)->not->toContain('other')
        ->and($url)->toContain('keep=1')
        ->and($url)->toContain('Password=%2A%2A%2A%2A%2A%2A%2A%2A');
});

it('answers 422 when neither the body nor the query carries a password', function (): void {
    $customer = Customer::factory()->create();

    deleteJson('/api/v1/customer/me', [], customerHeaders($customer))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('password');

    expect($customer->fresh()->isActive())->toBeTrue();
});

it('does not read a JSON body sent without a JSON content type', function (): void {
    $customer = Customer::factory()->create();

    $this->call(
        'DELETE',
        '/api/v1/customer/me',
        server: collect(customerHeaders($customer))
            ->mapWithKeys(fn (string $value, string $name): array => ['HTTP_'.mb_strtoupper(str_replace('-', '_', $name)) => $value])
            ->all() + ['CONTENT_TYPE' => 'text/plain', 'HTTP_ACCEPT' => 'application/json'],
        content: json_encode(['password' => 'password'], JSON_THROW_ON_ERROR),
    )->assertUnprocessable()->assertJsonValidationErrors('password');

    expect($customer->fresh()->isActive())->toBeTrue();
});
