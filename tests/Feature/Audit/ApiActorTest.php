<?php

declare(strict_types=1);

use App\Models\Customer;
use App\Models\User;
use App\Support\Audit\ApiAwareUserResolver;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use OwenIt\Auditing\Models\Audit;

use function Pest\Laravel\postJson;

beforeEach(function (): void {
    $this->target = User::factory()->create();

    Route::middleware(['api', 'auth:sanctum'])->post('api/v1/_probe/touch', function () {
        User::query()->findOrFail($this->target->id)->update(['name' => 'Touched By Probe']);

        return response()->noContent();
    });
});

function latestUserUpdateAudit(): Audit
{
    return Audit::query()
        ->where('auditable_type', User::class)
        ->where('event', 'updated')
        ->latest('id')
        ->firstOrFail();
}

it('records a staff token holder as the actor of an API change', function (): void {
    $staff = User::factory()->create();
    $headers = ['Authorization' => 'Bearer '.$staff->createToken('device')->plainTextToken];

    postJson('/api/v1/_probe/touch', [], $headers)->assertNoContent();

    $audit = latestUserUpdateAudit();
    expect($audit->user_type)->toBe($staff->getMorphClass())->and($audit->user_id)->toBe($staff->id);
});

it('records a customer token holder as the actor of an API change', function (): void {
    $customer = Customer::factory()->create();

    postJson('/api/v1/_probe/touch', [], customerHeaders($customer))->assertNoContent();

    $audit = latestUserUpdateAudit();
    expect($audit->user_type)->toBe($customer->getMorphClass())->and($audit->user_id)->toBe($customer->id);
});

it('still records the signed-in user as the actor in the dashboard', function (): void {
    $staff = User::factory()->create();
    $this->actingAs($staff);

    $this->target->update(['name' => 'Renamed In Dashboard']);

    $audit = latestUserUpdateAudit();
    expect($audit->user_type)->toBe($staff->getMorphClass())->and($audit->user_id)->toBe($staff->id);
});

it('does not name a token holder that is neither staff nor a customer', function (): void {
    $stranger = new class extends Illuminate\Foundation\Auth\User
    {
        use Laravel\Sanctum\HasApiTokens;
    };
    Sanctum::actingAs($stranger, ['*']);

    expect(ApiAwareUserResolver::resolve())->toBeNull();
});

it('records no actor when nobody is signed in', function (): void {
    $this->target->update(['name' => 'Changed By Console']);

    $audit = latestUserUpdateAudit();
    expect($audit->user_type)->toBeNull()->and($audit->user_id)->toBeNull();
});

it('does not carry the previous request\'s token holder into the next audit', function (): void {
    $staff = User::factory()->create();
    $customer = Customer::factory()->create();

    postJson('/api/v1/_probe/touch', [], ['Authorization' => 'Bearer '.$staff->createToken('device')->plainTextToken])->assertNoContent();
    expect(latestUserUpdateAudit()->user_id)->toBe($staff->id);

    forgetAuthGuards();
    User::query()->whereKey($this->target->id)->update(['name' => 'Reset']); // no model event, so no audit and no guard lookup

    postJson('/api/v1/_probe/touch', [], customerHeaders($customer))->assertNoContent();

    $audit = latestUserUpdateAudit();
    expect($audit->user_type)->toBe($customer->getMorphClass())->and($audit->user_id)->toBe($customer->id);
});

it('records no actor for a change a queue worker makes after an API request', function (): void {
    $staff = User::factory()->create();

    postJson('/api/v1/_probe/touch', [], ['Authorization' => 'Bearer '.$staff->createToken('device')->plainTextToken])->assertNoContent();

    // A worker has no request and no token: what it changes has no human actor.
    forgetAuthGuards();
    app()->instance('request', Request::create('/'));
    $this->target->update(['name' => 'Changed By Worker']);

    $audit = latestUserUpdateAudit();
    expect($audit->user_type)->toBeNull()->and($audit->user_id)->toBeNull();
});
