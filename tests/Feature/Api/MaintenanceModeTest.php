<?php

declare(strict_types=1);

use App\Models\Customer;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

it('answers 503 on an authenticated customer route while maintenance is on', function (): void {
    config(['mobile.maintenance' => ['active' => true, 'message' => 'Back at noon']]);

    getJson('/api/v1/customer/me', customerHeaders(Customer::factory()->create()))
        ->assertStatus(503)
        ->assertHeader('X-Maintenance-Mode', 'true')
        ->assertJsonPath('code', 'maintenance')
        ->assertJsonPath('maintenance', true)
        ->assertJsonPath('message', 'Back at noon')
        ->assertJsonStructure(['message', 'code', 'meta', 'maintenance', 'request_id']);
});

it('answers 503 on a public customer route and before authentication', function (): void {
    config(['mobile.maintenance' => ['active' => true, 'message' => null]]);

    postJson('/api/v1/customer/auth/login', ['email' => 'a@example.com', 'password' => 'x'])
        ->assertStatus(503)
        ->assertHeader('X-Maintenance-Mode', 'true')
        ->assertJsonPath('code', 'maintenance')
        ->assertJsonPath('message', __('api.maintenance'));

    getJson('/api/v1/customer/me')->assertStatus(503);
});

it('keeps the app status reachable so the app can show the maintenance screen', function (): void {
    config(['mobile.maintenance' => ['active' => true, 'message' => 'Back at noon']]);

    getJson('/api/v1/app/status')
        ->assertOk()
        ->assertHeaderMissing('X-Maintenance-Mode')
        ->assertJsonPath('data.maintenance.active', true);
});

it('serves customer routes normally when maintenance is off', function (): void {
    config(['mobile.maintenance' => ['active' => false, 'message' => 'Ignored']]);

    getJson('/api/v1/customer/me', customerHeaders(Customer::factory()->create()))
        ->assertOk()
        ->assertHeaderMissing('X-Maintenance-Mode');
});
