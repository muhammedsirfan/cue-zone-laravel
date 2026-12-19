<?php

declare(strict_types=1);

use App\Enums\FoundationPanel;
use App\Enums\FoundationRole;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use Illuminate\Testing\TestResponse;

/**
 * Issue an Inertia partial reload for the `users` prop, forcing evaluation of
 * the deferred collection. Returns the raw TestResponse.
 *
 * @param  array<string, mixed>  $query
 */
function usersTableRequest(array $query = []): TestResponse
{
    $version = app(HandleInertiaRequests::class)->version(request());

    return test()->get(route('admin.users.index', $query), [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) $version,
        'X-Inertia-Partial-Component' => 'shared/users/index',
        'X-Inertia-Partial-Data' => 'users',
    ]);
}

/**
 * Force evaluation of the deferred `users` prop and return its payload.
 *
 * @param  array<string, mixed>  $query
 * @return array{rows: array<int, mixed>, meta: array<string, mixed>, state: array<string, mixed>}
 */
function usersTableProps(array $query = []): array
{
    $response = usersTableRequest($query);
    $response->assertOk();

    return $response->json('props.users');
}

beforeEach(function (): void {
    // The super-admin actor holds the built-in `admin` role, so it is itself a
    // "main" user and hidden from the table. The 34 created users have no role
    // and remain visible (34 total).
    actingAsAdmin();

    User::factory()->count(34)->create();
});

it('paginates with the default per page', function (): void {
    $props = usersTableProps();

    expect($props['rows'])->toHaveCount(10)
        ->and($props['meta']['perPage'])->toBe(10)
        ->and($props['meta']['total'])->toBe(34);
});

it('hides built-in (main) users from the table', function (): void {
    // The generic users table manages sub-users only; holders of a built-in
    // role are administered through their own module.
    $main = User::factory()->create(['name' => 'Main User']);
    $main->assignRole(makePanelRole(FoundationRole::Admin->value, FoundationPanel::Admin, true));

    $names = collect(usersTableProps(['perPage' => 100])['rows'])->pluck('name');

    expect($names)->not->toContain('Main User');
});

it('respects a whitelisted perPage', function (): void {
    expect(usersTableProps(['perPage' => 20])['rows'])->toHaveCount(20);
});

it('clamps an out-of-whitelist perPage to the default', function (): void {
    expect(usersTableProps(['perPage' => 999_999])['meta']['perPage'])->toBe(10);
});

it('sorts ascending and descending via the spatie sort param', function (): void {
    $asc = collect(usersTableProps(['sort' => 'name', 'perPage' => 50])['rows'])
        ->pluck('name');
    $desc = collect(usersTableProps(['sort' => '-name', 'perPage' => 50])['rows'])
        ->pluck('name');

    expect($asc->values()->all())->toBe($asc->sort()->values()->all())
        ->and($desc->values()->all())->toBe($desc->sortDesc()->values()->all());
});

it('filters by partial name match', function (): void {
    User::factory()->create(['name' => 'Zylophone Xenon']);

    $rows = collect(usersTableProps(['filter' => ['name' => 'Zylophone']])['rows']);

    expect($rows)->toHaveCount(1)
        ->and($rows->first()['name'])->toBe('Zylophone Xenon');
});

it('filters by exact status', function (): void {
    User::factory()->count(3)->inactive()->create();

    $rows = usersTableProps(['filter' => ['status' => '0'], 'perPage' => 50])['rows'];

    // Status is exposed as the raw 0/1 int so the table's switch cell can bind it.
    expect(collect($rows)->pluck('status')->unique()->all())->toBe([0]);
});

it('runs a global search across name and email', function (): void {
    User::factory()->create(['email' => 'needle-search@example.com']);

    $rows = collect(usersTableProps(['filter' => ['search' => 'needle-search']])['rows']);

    expect($rows->pluck('email'))->toContain('needle-search@example.com');
});

it('rejects a disallowed filter with a 400', function (): void {
    usersTableRequest(['filter' => ['password' => 'x']])->assertStatus(400);
});

it('rejects a disallowed sort with a 400', function (): void {
    usersTableRequest(['sort' => 'password'])->assertStatus(400);
});
