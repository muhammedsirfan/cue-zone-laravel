<?php

declare(strict_types=1);

use App\Enums\ActionEnum;
use App\Enums\FoundationEntity;
use App\Enums\FoundationPanel;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use Tests\Fixtures\Enums\FixturePanel;

it('rejects guests', function (): void {
    $this->getJson(route('search.records', ['q' => 'ad']))->assertUnauthorized();
});

it('returns nothing for a term under two characters', function (): void {
    actingAsAdmin();
    $this->getJson(route('search.records', ['q' => 'a']))->assertOk()->assertExactJson(['groups' => []]);
});

it('finds users by name or email for a reader', function (): void {
    actingAsAdmin();
    User::factory()->create(['name' => 'Zelda Quark', 'email' => 'zq@example.test']);

    $this->getJson(route('search.records', ['q' => 'quark']))
        ->assertOk()
        ->assertJsonPath('groups.0.label', 'Users')
        ->assertJsonPath('groups.0.items.0.label', 'Zelda Quark')
        ->assertJsonPath('groups.0.items.0.description', 'zq@example.test');
});

it('caps each source at five hits', function (): void {
    actingAsAdmin();
    User::factory()->count(7)->create(['name' => 'Capped Person']);

    $this->getJson(route('search.records', ['q' => 'capped']))->assertJsonCount(5, 'groups.0.items');
});

it('matches a percent sign literally', function (): void {
    actingAsAdmin();
    User::factory()->create(['name' => 'Plain Name']);

    $this->getJson(route('search.records', ['q' => '%%']))->assertExactJson(['groups' => []]);
});

it('skips sources the user cannot read', function (): void {
    $this->actingAs(adminUserWith([]));
    User::factory()->create(['name' => 'Hidden Person']);

    $this->getJson(route('search.records', ['q' => 'hidden']))->assertExactJson(['groups' => []]);
});

it('is rate limited', function (): void {
    actingAsAdmin();

    foreach (range(1, 120) as $ignored) {
        $this->getJson(route('search.records', ['q' => 'zz']));
    }

    $this->getJson(route('search.records', ['q' => 'zz']))->assertTooManyRequests();
});

it('shows a panel reader only the users the index shows', function (): void {
    $reader = adminUserWith([FoundationEntity::Users->key(ActionEnum::Read)]);
    $this->actingAs($reader);

    $sibling = User::factory()->create(['name' => 'Scoped Sibling']);
    $sibling->assignRole($reader->roles->first());
    User::factory()->create(['name' => 'Scoped Roleless']);
    $mainUser = User::factory()->create(['name' => 'Scoped Main']);
    $mainUser->assignRole(makePanelRole(App\Enums\FoundationRole::Admin->value, FoundationPanel::Admin, true));

    $this->getJson(route('search.records', ['q' => 'scoped']))
        ->assertOk()
        ->assertJsonCount(1, 'groups.0.items')
        ->assertJsonPath('groups.0.items.0.label', 'Scoped Sibling');
});

it('links a user hit to an index filtered to that user', function (): void {
    actingAsAdmin();
    $user = User::factory()->create(['name' => 'Linked Person', 'email' => 'linked@example.test']);
    User::factory()->create(['name' => 'Other Person', 'email' => 'other@example.test']);

    $url = $this->getJson(route('search.records', ['q' => 'linked']))->json('groups.0.items.0.url');

    $version = app(HandleInertiaRequests::class)->version(request());

    $this->get($url, [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) $version,
        'X-Inertia-Partial-Component' => 'shared/users/index',
        'X-Inertia-Partial-Data' => 'users',
    ])->assertOk()
        ->assertJsonCount(1, 'props.users.rows')
        ->assertJsonPath('props.users.rows.0.uuid', $user->uuid);
});

it('finds roles by name for a reader', function (): void {
    $this->actingAs(adminUserWith([FoundationEntity::Roles->key(ActionEnum::Read)]));
    makePanelRole('Quark Keepers', FoundationPanel::Admin, false, 5);

    $this->getJson(route('search.records', ['q' => 'quark']))
        ->assertOk()
        ->assertJsonPath('groups.0.label', 'Roles')
        ->assertJsonPath('groups.0.items.0.label', 'Quark Keepers')
        ->assertJsonPath(
            'groups.0.items.0.url',
            route('admin.roles.index', ['filter[search]' => 'Quark Keepers']),
        );
});

it('omits the roles group for a user who cannot read roles', function (): void {
    $this->actingAs(adminUserWith([FoundationEntity::Users->key(ActionEnum::Read)]));
    makePanelRole('Quark Keepers', FoundationPanel::Admin, false, 5);

    $this->getJson(route('search.records', ['q' => 'quark']))
        ->assertOk()
        ->assertExactJson(['groups' => []]);
});

it('shows only roles from the reader own panel', function (): void {
    $this->actingAs(adminUserWith([FoundationEntity::Roles->key(ActionEnum::Read)]));
    makePanelRole('Quark Other Keepers', FixturePanel::Other, false, 5);

    $this->getJson(route('search.records', ['q' => 'quark']))
        ->assertOk()
        ->assertExactJson(['groups' => []]);
});
