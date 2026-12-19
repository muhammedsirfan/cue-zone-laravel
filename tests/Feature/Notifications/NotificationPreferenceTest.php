<?php

declare(strict_types=1);

use App\Enums\CampaignChannelEnum;
use App\Enums\NotificationCategoryEnum;
use App\Models\User;
use App\Models\UserNotificationPreference;
use Illuminate\Support\Facades\URL;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\patch;

it('records an opt-out for one channel and category', function (): void {
    $user = User::factory()->create();
    actingAs($user);

    patch(route('notifications.preferences.update'), [
        'channel' => CampaignChannelEnum::Mail->value,
        'category' => NotificationCategoryEnum::Marketing->value,
        'opted_out' => true,
    ])->assertRedirect();

    expect($user->notificationPreferences()->sole()->opted_out_at)->not->toBeNull();
});

it('clears an opt-out when the user turns it back on', function (): void {
    $user = User::factory()->create();
    actingAs($user);

    UserNotificationPreference::query()->create([
        'user_id' => $user->id,
        'channel' => CampaignChannelEnum::Mail->value,
        'category' => NotificationCategoryEnum::Marketing->value,
        'opted_out_at' => now(),
    ]);

    patch(route('notifications.preferences.update'), [
        'channel' => CampaignChannelEnum::Mail->value,
        'category' => NotificationCategoryEnum::Marketing->value,
        'opted_out' => false,
    ])->assertRedirect();

    expect($user->notificationPreferences()->sole()->opted_out_at)->toBeNull();
});

it('refuses to opt a user out of security notifications', function (): void {
    $user = User::factory()->create();
    actingAs($user);

    // The UI renders this locked, but a hand-crafted request must fail too.
    patch(route('notifications.preferences.update'), [
        'channel' => CampaignChannelEnum::Mail->value,
        'category' => NotificationCategoryEnum::Security->value,
        'opted_out' => true,
    ])->assertStatus(422);

    expect($user->notificationPreferences()->count())->toBe(0);
});

it('keeps one user\'s preferences out of another\'s', function (): void {
    $user = User::factory()->create();
    $other = User::factory()->create();
    actingAs($user);

    patch(route('notifications.preferences.update'), [
        'channel' => CampaignChannelEnum::Mail->value,
        'category' => NotificationCategoryEnum::Marketing->value,
        'opted_out' => true,
    ]);

    expect($other->notificationPreferences()->count())->toBe(0);
});

it('rejects an unsubscribe link with a tampered signature', function (): void {
    $user = User::factory()->create();

    $url = URL::signedRoute('notifications.unsubscribe', [
        'user' => $user->uuid,
        'channel' => CampaignChannelEnum::Mail->value,
        'category' => NotificationCategoryEnum::Marketing->value,
    ]);

    get($url.'&tampered=1')->assertForbidden();

    expect($user->notificationPreferences()->count())->toBe(0);
});

it('will not unsubscribe from security through a signed link either', function (): void {
    $user = User::factory()->create();

    $url = URL::signedRoute('notifications.unsubscribe', [
        'user' => $user->uuid,
        'channel' => CampaignChannelEnum::Mail->value,
        'category' => NotificationCategoryEnum::Security->value,
    ]);

    get($url)->assertStatus(422);

    expect($user->notificationPreferences()->count())->toBe(0);
});
