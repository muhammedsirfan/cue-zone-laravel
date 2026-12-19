<?php

declare(strict_types=1);

use App\Contracts\Panel;
use App\Enums\FoundationPanel;
use App\Models\SavedTableView;
use App\Models\User;
use App\Support\DataTable\DataTable;
use App\Support\DataTable\SavedViews;
use App\Support\Privacy\UserDataExporter;
use App\Support\Privacy\UserEraser;
use Tests\Fixtures\Enums\FixturePanel;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\delete;
use function Pest\Laravel\deleteJson;
use function Pest\Laravel\patch;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;

function panelUser(Panel $panel = FoundationPanel::Admin): User
{
    $user = User::factory()->create();
    $user->assignRole(makePanelRole("views-{$panel->value}", $panel));

    return $user;
}

/**
 * The `views` a table payload ships to $user, built on a stand-in table.
 *
 * @param  array<int, string>  $filters
 * @return array<int, array<string, mixed>>|null
 */
function viewsPayload(User $user, string $tableKey = 'products', array $filters = ['name', 'status', 'trashed'], bool $withViews = true): ?array
{
    actingAs($user);

    $table = DataTable::for(User::query())->allowedFilters($filters)->allowedSorts(['name']);

    return ($withViews ? $table->savedViews($tableKey) : $table)->toArray()['views'] ?? null;
}

/** @return array<string, mixed> */
function viewBody(array $overrides = []): array
{
    return [
        'table_key' => 'products',
        'name' => 'Active cheap',
        'is_shared' => false,
        'state' => [
            'filter' => ['status' => '1'],
            'tab' => ['trashed' => 'without'],
            'sort' => '-name',
            'perPage' => 20,
            'columns' => ['name' => true, 'type' => false],
            'cardFields' => ['name', 'status'],
        ],
        ...$overrides,
    ];
}

it('a user saves a view and sees it in the table payload', function (): void {
    $user = panelUser();
    actingAs($user);

    post(route('table-views.store'), viewBody())->assertRedirect();

    $view = SavedTableView::query()->sole();
    expect($view->user_id)->toBe($user->id)
        ->and($view->panel)->toBe('admin')
        ->and($view->uuid)->toBeString();

    expect(viewsPayload($user))->toEqual([[
        'uuid' => $view->uuid,
        'name' => 'Active cheap',
        'state' => viewBody()['state'],
        'shared' => false,
        'mine' => true,
    ]]);
});

it('takes the panel from the owner, never from the request', function (): void {
    actingAs(panelUser(FoundationPanel::Admin));

    post(route('table-views.store'), viewBody(['panel' => 'staff']))->assertRedirect();

    expect(SavedTableView::query()->sole()->panel)->toBe('admin');
});

it('shows shared views to other users in the same panel only', function (): void {
    $owner = panelUser(FoundationPanel::Admin);
    $sameRole = panelUser(FoundationPanel::Admin);
    $otherPanel = panelUser(FixturePanel::Other);
    SavedTableView::factory()->shared()->create(['user_id' => $owner->id, 'name' => 'Team view']);

    expect(viewsPayload($sameRole))->toHaveCount(1)
        ->and(viewsPayload($sameRole)[0])->toMatchArray(['name' => 'Team view', 'shared' => true, 'mine' => false])
        // A user whose role belongs to an unregistered panel gets no `views` payload, so ask the query directly.
        ->and(SavedViews::forTable($otherPanel, FixturePanel::Other, 'products', ['name']))->toBe([]);
});

it('stops showing a shared view once its owner leaves the panel', function (): void {
    $owner = panelUser(FoundationPanel::Admin);
    $colleague = panelUser(FoundationPanel::Admin);
    SavedTableView::factory()->shared()->create(['user_id' => $owner->id, 'name' => 'Team view']);

    $owner->syncRoles([makePanelRole('views-other', FixturePanel::Other)]);

    expect(viewsPayload($colleague))->toBe([]);
});

it('keeps a shared view to its own table', function (): void {
    $owner = panelUser();
    SavedTableView::factory()->shared()->create(['user_id' => $owner->id, 'table_key' => 'users']);

    expect(viewsPayload($owner, 'products'))->toBe([]);
});

it('never shows a private view to another user', function (): void {
    $owner = panelUser();
    $other = panelUser();
    SavedTableView::factory()->create(['user_id' => $owner->id, 'name' => 'Mine']);

    expect(viewsPayload($other))->toBe([]);
});

it('lists own views first, then by name', function (): void {
    $me = panelUser();
    $them = panelUser();
    SavedTableView::factory()->shared()->create(['user_id' => $them->id, 'name' => 'Alpha']);
    SavedTableView::factory()->create(['user_id' => $me->id, 'name' => 'Zulu']);
    SavedTableView::factory()->create(['user_id' => $me->id, 'name' => 'Bravo']);

    expect(collect(viewsPayload($me))->pluck('name')->all())->toBe(['Bravo', 'Zulu', 'Alpha']);
});

it('lets only the owner rename, share or delete', function (): void {
    $owner = panelUser();
    $other = panelUser();
    $view = SavedTableView::factory()->shared()->create(['user_id' => $owner->id, 'name' => 'Original']);

    actingAs($other);
    patch(route('table-views.update', $view), ['name' => 'Hijacked'])->assertForbidden();
    patch(route('table-views.update', $view), ['is_shared' => false])->assertForbidden();
    delete(route('table-views.destroy', $view))->assertForbidden();

    expect($view->fresh())->name->toBe('Original')->is_shared->toBeTrue();

    actingAs($owner);
    patch(route('table-views.update', $view), ['name' => 'Renamed', 'is_shared' => false])->assertRedirect();
    expect($view->fresh())->name->toBe('Renamed')->is_shared->toBeFalse();

    delete(route('table-views.destroy', $view))->assertRedirect();
    expect(SavedTableView::query()->count())->toBe(0);
});

it('overwrites a views state without changing its panel or table', function (): void {
    $owner = panelUser();
    $view = SavedTableView::factory()->create(['user_id' => $owner->id]);
    actingAs($owner);

    patch(route('table-views.update', $view), ['state' => ['sort' => 'name'], 'table_key' => 'users', 'panel' => 'staff'])
        ->assertRedirect();

    expect($view->fresh())->state->toBe(['sort' => 'name'])->table_key->toBe('products')->panel->toBe('admin');
});

it('resolves views by uuid, not by id', function (): void {
    $owner = panelUser();
    $view = SavedTableView::factory()->create(['user_id' => $owner->id]);
    actingAs($owner);

    delete(route('table-views.destroy', ['savedTableView' => $view->id]))->assertNotFound();
    expect(SavedTableView::query()->count())->toBe(1);
});

it('requires a signed-in user', function (): void {
    $view = SavedTableView::factory()->create();

    postJson(route('table-views.store'), viewBody())->assertUnauthorized();
    patchJson(route('table-views.update', $view), ['name' => 'x'])->assertUnauthorized();
    deleteJson(route('table-views.destroy', $view))->assertUnauthorized();
});

it('refuses a user who has no panel to scope the view to', function (): void {
    actingAs(User::factory()->create());

    postJson(route('table-views.store'), viewBody())->assertForbidden();
});

it('keeps names unique per user, panel and table', function (): void {
    $user = panelUser();
    actingAs($user);

    postJson(route('table-views.store'), viewBody())->assertRedirect();
    postJson(route('table-views.store'), viewBody())->assertUnprocessable()->assertJsonValidationErrors('name');

    postJson(route('table-views.store'), viewBody(['table_key' => 'users']))->assertRedirect();

    actingAs(panelUser());
    postJson(route('table-views.store'), viewBody())->assertRedirect();

    expect(SavedTableView::query()->count())->toBe(3);
});

it('rejects renaming onto a name the owner already uses, but not onto itself', function (): void {
    $owner = panelUser();
    SavedTableView::factory()->create(['user_id' => $owner->id, 'name' => 'Taken']);
    $view = SavedTableView::factory()->create(['user_id' => $owner->id, 'name' => 'Free']);
    actingAs($owner);

    patchJson(route('table-views.update', $view), ['name' => 'Taken'])->assertUnprocessable()->assertJsonValidationErrors('name');
    patchJson(route('table-views.update', $view), ['name' => 'Free', 'is_shared' => true])->assertRedirect();
});

it('answers a save that loses the race for a name as a validation error', function (): void {
    $user = panelUser();
    actingAs($user);

    // The twin request commits between this one's validation and its insert.
    $raced = false;
    SavedTableView::creating(function (SavedTableView $view) use (&$raced): void {
        if ($raced) {
            return;
        }

        $raced = true;
        SavedTableView::factory()->create([
            'user_id' => $view->user_id,
            'panel' => $view->panel,
            'table_key' => $view->table_key,
            'name' => $view->name,
        ]);
    });

    postJson(route('table-views.store'), viewBody())
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name' => 'The name has already been taken.']);

    // The write runs in its own savepoint so the request can carry on after the
    // constraint error; the stand-in twin was created inside it, so it rolls
    // back too. A real twin commits in its own request and stays.
    expect(SavedTableView::query()->count())->toBe(0);
});

it('answers a rename that loses the race for a name as a validation error', function (): void {
    $owner = panelUser();
    $view = SavedTableView::factory()->create(['user_id' => $owner->id, 'name' => 'Free']);
    actingAs($owner);

    SavedTableView::updating(function () use ($view): void {
        SavedTableView::factory()->create([
            'user_id' => $view->user_id,
            'panel' => $view->panel,
            'table_key' => $view->table_key,
            'name' => 'Raced',
        ]);
    });

    patchJson(route('table-views.update', $view), ['name' => 'Raced'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name' => 'The name has already been taken.']);

    expect($view->fresh()->name)->toBe('Free');
});

it('validates a precognitive save without writing it', function (): void {
    $user = panelUser();
    $view = SavedTableView::factory()->create(['user_id' => $user->id, 'name' => 'Taken']);
    actingAs($user);

    $this->withPrecognition()->postJson(route('table-views.store'), viewBody(['name' => 'Typed so far']))->assertNoContent();
    $this->withPrecognition()->postJson(route('table-views.store'), viewBody(['name' => 'Taken']))->assertUnprocessable();
    $this->withPrecognition()->patchJson(route('table-views.update', $view), ['name' => 'Renamed while typing'])->assertNoContent();

    expect(SavedTableView::query()->count())->toBe(1)
        ->and($view->fresh()->name)->toBe('Taken');
});

it('caps how many views one user keeps per table', function (): void {
    $user = panelUser();
    SavedTableView::factory()->count(50)->create(['user_id' => $user->id]);
    actingAs($user);

    postJson(route('table-views.store'), viewBody(['name' => 'One too many']))->assertUnprocessable()->assertJsonValidationErrors('name');
});

it('drops filter, tab and sort keys the table does not allow on read', function (): void {
    $user = panelUser();
    SavedTableView::factory()->create(['user_id' => $user->id, 'state' => [
        'filter' => ['status' => '1', 'retired_column' => 'x'],
        'tab' => ['trashed' => 'only', 'status' => 'a'],
        'sort' => '-name,-gone',
        'perPage' => 20,
        'columns' => ['name' => true],
    ]]);

    $state = viewsPayload($user, filters: ['status'])[0]['state'];

    expect($state['filter'])->toBe(['status' => '1'])
        ->and($state['tab'])->toBe(['status' => 'a'])
        ->and($state['sort'])->toBe('-name')
        ->and($state['perPage'])->toBe(20)
        ->and($state['columns'])->toBe(['name' => true]);
});

it('loads a stale view without erroring the table', function (): void {
    $user = panelUser();
    SavedTableView::factory()->create(['user_id' => $user->id, 'state' => [
        'filter' => ['gone' => 'x'],
        'sort' => 'gone',
    ]]);

    $state = viewsPayload($user)[0]['state'];

    expect($state['filter'])->toBe([])->and($state['sort'])->toBeNull();
});

it('names the state when it is over 8 KB', function (): void {
    actingAs(panelUser());

    postJson(route('table-views.store'), viewBody(['state' => ['filter' => ['name' => str_repeat('x', 9000)]]]))
        ->assertJsonValidationErrorFor('state');
});

it('rejects a malformed or oversized state', function (array $state): void {
    actingAs(panelUser());

    postJson(route('table-views.store'), viewBody(['state' => $state]))
        ->assertUnprocessable();
    expect(SavedTableView::query()->count())->toBe(0);
})->with([
    'over 8 KB' => [['filter' => ['name' => str_repeat('x', 9000)]]],
    'many keys over 8 KB' => [['columns' => array_fill_keys(array_map(fn (int $i): string => "c{$i}", range(1, 600)), true)]],
    'unknown top-level key' => [['filter' => [], 'script' => 'x']],
    'filter not an array' => [['filter' => 'status']],
    'filter value is an object' => [['filter' => ['status' => ['a' => ['b' => 'c']]]]],
    'filter key with symbols' => [['filter' => ['a b<script>' => '1']]],
    'columns not boolean' => [['columns' => ['name' => 'yes']]],
    'perPage not an int' => [['perPage' => 'lots']],
    'cardFields not strings' => [['cardFields' => [['x']]]],
    'sort not a string' => [['sort' => ['name']]],
    'empty body' => [[]],
]);

it('rejects an empty, too long or missing name and a bad table key', function (array $overrides): void {
    actingAs(panelUser());

    postJson(route('table-views.store'), viewBody($overrides))->assertUnprocessable();
})->with([
    'blank name' => [['name' => '']],
    'name too long' => [['name' => str_repeat('n', 61)]],
    'bad table key' => [['table_key' => 'Products Table!']],
    'long table key' => [['table_key' => str_repeat('a', 121)]],
    'no table key' => [['table_key' => null]],
]);

it('ships the table key beside the views, so a save lands under the key the table reads', function (): void {
    actingAs(panelUser());

    $payload = DataTable::for(User::query())->allowedFilters(['name'])->savedViews('products')->toArray();

    expect($payload)->toMatchArray(['viewsKey' => 'products', 'views' => []]);
    expect(DataTable::for(User::query())->toArray())->not->toHaveKey('viewsKey');
});

it('has no views key on a table that did not ask for saved views', function (): void {
    $user = panelUser();
    SavedTableView::factory()->create(['user_id' => $user->id]);

    expect(viewsPayload($user, withViews: false))->toBeNull();

    actingAs($user);
    expect(DataTable::for(User::query())->toArray())->not->toHaveKey('views');
});

it('audits who created, shared and deleted a view, without its state', function (): void {
    $owner = panelUser();
    actingAs($owner);

    post(route('table-views.store'), viewBody(['state' => ['filter' => ['name' => 'secret search']]]))->assertRedirect();
    $view = SavedTableView::query()->sole();
    patch(route('table-views.update', $view), ['is_shared' => true])->assertRedirect();
    delete(route('table-views.destroy', $view))->assertRedirect();

    $audits = $view->audits()->orderBy('id')->get();

    expect($audits->pluck('event')->all())->toBe(['created', 'updated', 'deleted'])
        ->and($audits->every(fn ($audit): bool => $audit->user_id === $owner->id))->toBeTrue()
        ->and(json_encode($audits->map->getModified()))->not->toContain('secret search');
});

it('erases a users views and exports them', function (): void {
    $user = panelUser();
    $bystander = panelUser();
    SavedTableView::factory()->create(['user_id' => $user->id, 'name' => 'Export me', 'state' => ['sort' => 'name']]);
    SavedTableView::factory()->create(['user_id' => $bystander->id, 'name' => 'Not yours']);

    $export = app(UserDataExporter::class)->toArray($user);
    $json = json_encode($export);

    expect($export['data'])->toHaveKey('saved_table_views')
        ->and($json)->toContain('Export me')->toContain('products')->not->toContain('Not yours');

    app(UserEraser::class)->erase($user);

    expect(SavedTableView::query()->where('user_id', $user->id)->count())->toBe(0)
        ->and(SavedTableView::query()->where('user_id', $bystander->id)->count())->toBe(1);
});

it('does not let the super-admin change or delete another users view', function (): void {
    $view = SavedTableView::factory()->shared()->create(['user_id' => panelUser()->id, 'name' => 'Theirs']);
    actingAsAdmin();

    patch(route('table-views.update', $view), ['name' => 'Taken over'])->assertForbidden();
    delete(route('table-views.destroy', $view))->assertForbidden();

    expect($view->fresh()->name)->toBe('Theirs');
});
