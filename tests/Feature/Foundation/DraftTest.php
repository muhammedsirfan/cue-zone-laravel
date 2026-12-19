<?php

declare(strict_types=1);

use App\Models\Draft;
use App\Models\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\deleteJson;
use function Pest\Laravel\postJson;

it('stores one draft per user and form key', function (): void {
    $user = User::factory()->create();
    actingAs($user);

    postJson(route('drafts.store'), ['form_key' => 'products.create', 'payload' => ['name' => 'A']])
        ->assertOk()->assertJsonStructure(['saved_at']);
    postJson(route('drafts.store'), ['form_key' => 'products.create', 'payload' => ['name' => 'B']])
        ->assertOk();

    expect(Draft::query()->where('user_id', $user->id)->count())->toBe(1)
        ->and(Draft::query()->first()->payload)->toBe(['name' => 'B']);
});

it('never touches another user\'s draft', function (): void {
    $other = Draft::factory()->create(['form_key' => 'products.create', 'payload' => ['name' => 'theirs']]);
    actingAs(User::factory()->create());

    postJson(route('drafts.store'), ['form_key' => 'products.create', 'payload' => ['name' => 'mine']])->assertOk();
    deleteJson(route('drafts.destroy', 'products.create'))->assertNoContent();

    expect($other->fresh()->payload)->toBe(['name' => 'theirs']);
});

it('rejects invalid input', function (array $body): void {
    actingAs(User::factory()->create());

    postJson(route('drafts.store'), $body)->assertUnprocessable();
})->with([
    'bad key' => [['form_key' => 'Products Create!', 'payload' => ['a' => 1]]],
    'missing payload' => [['form_key' => 'products.create']],
    'oversized payload' => [['form_key' => 'products.create', 'payload' => ['blob' => str_repeat('x', 70_000)]]],
]);

it('strips password fields at any depth', function (): void {
    actingAs(User::factory()->create());

    postJson(route('drafts.store'), [
        'form_key' => 'users.create',
        'payload' => ['name' => 'A', 'password' => 'secret', 'nested' => ['new_password_confirmation' => 'x', 'keep' => 1]],
    ])->assertOk();

    expect(Draft::query()->first()->payload)->toBe(['name' => 'A', 'nested' => ['keep' => 1]]);
});

it('requires authentication', function (): void {
    postJson(route('drafts.store'), ['form_key' => 'a', 'payload' => ['b' => 1]])->assertUnauthorized();
});

it('prunes drafts older than 30 days', function (): void {
    $old = Draft::factory()->create(['updated_at' => now()->subDays(31)]);
    $fresh = Draft::factory()->create();

    $this->artisan('model:prune', ['--model' => [Draft::class]])->assertSuccessful();

    expect(Draft::query()->find($old->id))->toBeNull()
        ->and(Draft::query()->find($fresh->id))->not->toBeNull();
});
