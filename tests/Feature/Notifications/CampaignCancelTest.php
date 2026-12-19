<?php

declare(strict_types=1);

use App\Enums\CampaignStateEnum;
use App\Models\NotificationCampaign;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\post;

it('cancels a scheduled campaign so the scheduler skips it', function (): void {
    actingAsAdmin();
    $campaign = NotificationCampaign::factory()->due()->create();

    post(route('admin.notifications.cancel', $campaign))->assertRedirect();

    expect($campaign->fresh()->state)->toBe(CampaignStateEnum::Cancelled)
        ->and($campaign->fresh()->scheduled_at)->toBeNull()
        ->and(NotificationCampaign::query()->due()->count())->toBe(0);
});

it('cancels a draft', function (): void {
    actingAsAdmin();
    $campaign = NotificationCampaign::factory()->create(['state' => CampaignStateEnum::Draft]);

    post(route('admin.notifications.cancel', $campaign))->assertRedirect();

    expect($campaign->fresh()->state)->toBe(CampaignStateEnum::Cancelled);
});

it('refuses to cancel a campaign that already sent', function (): void {
    actingAsAdmin();
    $campaign = NotificationCampaign::factory()->sent()->create();

    // Cancelling something already delivered would be a lie about what happened.
    post(route('admin.notifications.cancel', $campaign))->assertStatus(422);

    expect($campaign->fresh()->state)->toBe(CampaignStateEnum::Sent);
});

it('keeps the record rather than deleting it', function (): void {
    actingAsAdmin();
    $campaign = NotificationCampaign::factory()->due()->create();

    post(route('admin.notifications.cancel', $campaign));

    // A cancelled campaign is still auditable; a deleted one is not.
    expect(NotificationCampaign::query()->whereKey($campaign->id)->exists())->toBeTrue();
});

it('blocks a user without update permission', function (): void {
    actingAs(adminUserWith(['read.notifications']));
    $campaign = NotificationCampaign::factory()->due()->create();

    post(route('admin.notifications.cancel', $campaign))->assertForbidden();

    expect($campaign->fresh()->state)->toBe(CampaignStateEnum::Scheduled);
});
