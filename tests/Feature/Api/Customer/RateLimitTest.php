<?php

declare(strict_types=1);

use App\Models\Customer;
use Illuminate\Support\Facades\Route;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

it('limits the public auth routes to ten a minute per IP', function (): void {
    foreach (range(1, 10) as $i) {
        postJson('/api/v1/customer/auth/login', ['email' => "nobody{$i}@example.com", 'password' => 'x', 'device_name' => 'd'])
            ->assertUnprocessable();
    }

    postJson('/api/v1/customer/auth/login', ['email' => 'nobody11@example.com', 'password' => 'x', 'device_name' => 'd'])
        ->assertStatus(429)
        ->assertHeader('Retry-After');
});

it('limits authenticated calls to sixty a minute per customer', function (): void {
    Route::middleware(['api', 'auth:sanctum', 'customer', 'throttle:mobile-api'])
        ->get('api/v1/_probe/limited', fn () => response()->noContent());

    $first = Customer::factory()->create();
    $second = Customer::factory()->create();
    $headers = customerHeaders($first);

    foreach (range(1, 60) as $ignored) {
        getJson('/api/v1/_probe/limited', $headers)->assertNoContent();
    }

    getJson('/api/v1/_probe/limited', $headers)->assertStatus(429);

    // Same IP, different customer: a different bucket.
    forgetAuthGuards();
    getJson('/api/v1/_probe/limited', customerHeaders($second))->assertNoContent();
});
