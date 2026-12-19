<?php

declare(strict_types=1);

use App\Models\Customer;
use App\Models\User;
use Illuminate\Support\Facades\Route;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;

/*
 * Laravel honours `_method` and `X-HTTP-Method-Override` when it matches a
 * route, so a POST could reach a DELETE route past whatever only guards the
 * POST (a proxy rule, an idempotency key). An API client can send the real verb.
 */

beforeEach(function (): void {
    $this->deleted = 0;

    Route::middleware('api')->delete('api/v1/_probe/override', function (): array {
        $this->deleted++;

        return ['deleted' => true];
    });
    Route::middleware('api')->post('api/v1/_probe/override', fn (): array => ['posted' => true]);

    Route::middleware('web')->delete('_probe/web-override', function (): string {
        $this->deleted++;

        return 'deleted';
    });
});

it('refuses a _method field on an api POST and never reaches the DELETE route', function (): void {
    postJson('api/v1/_probe/override', ['_method' => 'DELETE'])
        ->assertStatus(400)
        ->assertJsonPath('code', 'method_override_not_allowed')
        ->assertJsonStructure(['message', 'code', 'meta', 'request_id']);

    expect($this->deleted)->toBe(0);
});

it('refuses a _method query parameter on an api POST', function (): void {
    postJson('api/v1/_probe/override?_method=DELETE')->assertStatus(400);

    expect($this->deleted)->toBe(0);
});

it('refuses an X-HTTP-Method-Override header on an api POST', function (): void {
    postJson('api/v1/_probe/override', [], ['X-HTTP-Method-Override' => 'DELETE'])->assertStatus(400);

    expect($this->deleted)->toBe(0);
});

it('words the refusal in the requested locale', function (): void {
    postJson('api/v1/_probe/override', ['_method' => 'DELETE'], ['Accept-Language' => 'ar'])
        ->assertStatus(400)
        ->assertJsonPath('message', trans('api.method_override_not_allowed', [], 'ar'));
});

it('lets a real DELETE and a plain POST through the api', function (): void {
    deleteJson('api/v1/_probe/override')->assertOk()->assertJson(['deleted' => true]);
    postJson('api/v1/_probe/override', ['name' => 'x'])->assertOk()->assertJson(['posted' => true]);

    expect($this->deleted)->toBe(1);
});

it('keeps _method on web forms', function (): void {
    post('_probe/web-override', ['_method' => 'DELETE'])->assertOk();

    expect($this->deleted)->toBe(1);
});

it('is on the api group and not on the web group', function (): void {
    $groups = app('router')->getMiddlewareGroups();

    expect($groups['api'])->toContain(App\Http\Middleware\RejectMethodOverride::class)
        ->and($groups['web'])->not->toContain(App\Http\Middleware\RejectMethodOverride::class);
});

it('refuses a form-encoded _method on an api POST', function (): void {
    post('api/v1/_probe/override', ['_method' => 'DELETE'], ['Accept' => 'application/json'])->assertStatus(400);

    expect($this->deleted)->toBe(0);
});

it('refuses the override on a real api route and leaves the customer in place', function (): void {
    $customer = Customer::factory()->create();

    postJson('/api/v1/customer/me', ['_method' => 'DELETE', 'password' => 'password'], customerHeaders($customer))
        ->assertStatus(400);

    forgetAuthGuards();
    postJson('/api/v1/customer/me?_method=DELETE', [], customerHeaders($customer))->assertStatus(400);

    expect(Customer::query()->whereKey($customer->getKey())->exists())->toBeTrue();
});

it('still sends a web form through _method to its PUT route', function (): void {
    $user = User::factory()->create();
    $password = str_repeat('a', 20);

    $this->actingAs($user)
        ->from(route('password.edit'))
        ->post(route('password.update'), [
            '_method' => 'PUT',
            'current_password' => 'password',
            'password' => $password,
            'password_confirmation' => $password,
        ])
        ->assertSessionHasNoErrors();

    expect(Illuminate\Support\Facades\Hash::check($password, $user->refresh()->password))->toBeTrue();
});

it('still sends a web form through _method to its PATCH and DELETE routes', function (): void {
    actingAsAdmin();
    makePanelRole('admin-member', App\Enums\FoundationPanel::Admin, false, 10);
    $member = User::factory()->create();

    $this->post(route('admin.users.update', $member->uuid), [
        '_method' => 'PATCH',
        'name' => 'Renamed',
        'email' => $member->email,
        'role' => 'admin-member',
    ])->assertSessionHasNoErrors();

    expect($member->refresh()->name)->toBe('Renamed');

    $this->post(route('admin.users.destroy', $member->uuid), ['_method' => 'DELETE'])->assertSessionHasNoErrors();

    expect(User::query()->whereKey($member->getKey())->exists())->toBeFalse();
});
