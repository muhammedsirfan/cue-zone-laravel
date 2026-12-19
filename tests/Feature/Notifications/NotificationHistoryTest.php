<?php

declare(strict_types=1);

use App\Enums\NotificationCategoryEnum;
use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\deleteJson;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patch;
use function Pest\Laravel\patchJson;

/**
 * @param  array<string, mixed>  $overrides
 */
function inboxNotification(User $user, NotificationCategoryEnum $category, array $overrides = []): DatabaseNotification
{
    return $user->notifications()->create([
        'id' => (string) Str::uuid(),
        'type' => App\Notifications\CampaignInApp::class,
        'data' => ['title' => "{$category->value} item", 'body' => '', 'link' => null, 'category' => $category->value],
        ...$overrides,
    ]);
}

it('filters the inbox to one category', function (): void {
    $user = User::factory()->create();
    inboxNotification($user, NotificationCategoryEnum::Account);
    inboxNotification($user, NotificationCategoryEnum::Marketing);
    inboxNotification($user, NotificationCategoryEnum::Marketing);

    actingAs($user);

    getJson(route('inbox.index', ['category' => 'marketing']))
        ->assertOk()
        ->assertJsonCount(2, 'notifications')
        ->assertJsonPath('notifications.0.category', 'marketing');
});

it('rejects an unknown category', function (): void {
    actingAs(User::factory()->create());

    getJson(route('inbox.index', ['category' => 'gossip']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('category');
});

it('counts unread notifications per category', function (): void {
    $user = User::factory()->create();
    inboxNotification($user, NotificationCategoryEnum::Account);
    inboxNotification($user, NotificationCategoryEnum::Marketing);
    inboxNotification($user, NotificationCategoryEnum::Marketing);
    inboxNotification($user, NotificationCategoryEnum::Marketing, ['read_at' => now()]);

    actingAs($user);

    getJson(route('inbox.index'))
        ->assertOk()
        ->assertJsonPath('unread', 3)
        ->assertJsonPath('unread_by_category', ['security' => 0, 'account' => 1, 'service' => 0, 'marketing' => 2]);
});

it('keeps the unread counts unfiltered when the list is filtered', function (): void {
    $user = User::factory()->create();
    inboxNotification($user, NotificationCategoryEnum::Account);
    inboxNotification($user, NotificationCategoryEnum::Marketing);

    actingAs($user);

    getJson(route('inbox.index', ['category' => 'account']))
        ->assertJsonPath('unread', 2)
        ->assertJsonPath('unread_by_category.marketing', 1);
});

it('marks only one category read', function (): void {
    $user = User::factory()->create();
    inboxNotification($user, NotificationCategoryEnum::Account);
    inboxNotification($user, NotificationCategoryEnum::Marketing);

    actingAs($user);

    patch(route('inbox.read-all'), ['category' => 'marketing'])->assertRedirect();

    expect($user->unreadNotifications()->count())->toBe(1)
        ->and($user->unreadNotifications()->sole()->data['category'])->toBe('account');
});

it('rejects an unknown category when marking read', function (): void {
    actingAs(User::factory()->create());

    patchJson(route('inbox.read-all'), ['category' => 'gossip'])->assertUnprocessable();
});

it('paginates the history page for the signed-in user only', function (): void {
    $user = User::factory()->create();
    $stranger = User::factory()->create();

    foreach (range(1, 25) as $ignored) {
        inboxNotification($user, NotificationCategoryEnum::Account);
    }
    inboxNotification($stranger, NotificationCategoryEnum::Account);

    actingAs($user);

    get(route('notifications.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('notifications/index')
            ->has('notifications.data', 20)
            ->where('notifications.total', 25)
            ->where('category', null));

    get(route('notifications.index', ['page' => 2]))
        ->assertInertia(fn ($page) => $page->has('notifications.data', 5));
});

it('filters the history page by category', function (): void {
    $user = User::factory()->create();
    inboxNotification($user, NotificationCategoryEnum::Account);
    inboxNotification($user, NotificationCategoryEnum::Marketing);

    actingAs($user);

    get(route('notifications.index', ['category' => 'marketing']))
        ->assertInertia(fn ($page) => $page
            ->has('notifications.data', 1)
            ->where('category', 'marketing'));
});

it('does not open the history page to guests', function (): void {
    get(route('notifications.index'))->assertRedirect();
});

it('reports the unread total on the history page, counting rows without a category', function (): void {
    $user = User::factory()->create();
    inboxNotification($user, NotificationCategoryEnum::Account);
    $user->notifications()->create([
        'id' => (string) Str::uuid(),
        'type' => App\Notifications\CampaignInApp::class,
        'data' => ['title' => 'No category', 'body' => '', 'link' => null],
    ]);

    actingAs($user);

    get(route('notifications.index'))
        ->assertInertia(fn ($page) => $page
            ->where('unread', 2)
            ->where('unreadByCategory.account', 1)
            ->missing('categories'));
});

it('never lists, reads or deletes another user\'s notifications', function (): void {
    $owner = User::factory()->create();
    $stranger = User::factory()->create();
    $notification = inboxNotification($owner, NotificationCategoryEnum::Account);

    actingAs($stranger);

    getJson(route('inbox.index'))
        ->assertOk()
        ->assertJsonPath('unread', 0)
        ->assertJsonCount(0, 'notifications');

    get(route('notifications.index'))
        ->assertInertia(fn ($page) => $page->has('notifications.data', 0)->where('unread', 0));

    patchJson(route('inbox.read', ['notification' => $notification->id]))->assertNotFound();
    deleteJson(route('inbox.destroy', ['notification' => $notification->id]))->assertNotFound();

    patch(route('inbox.read-all'))->assertRedirect();

    expect($notification->fresh())->not->toBeNull()
        ->and($notification->fresh()->read_at)->toBeNull();
});
