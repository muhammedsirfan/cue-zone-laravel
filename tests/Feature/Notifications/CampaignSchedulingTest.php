<?php

declare(strict_types=1);

use App\Enums\CampaignStateEnum;
use App\Jobs\SendNotificationCampaignJob;
use App\Models\NotificationCampaign;
use Illuminate\Support\Facades\Bus;

use function Pest\Laravel\artisan;

it('queues a campaign whose scheduled time has passed', function (): void {
    Bus::fake();

    $campaign = NotificationCampaign::factory()->due()->create();

    artisan('push:dispatch-due')->assertSuccessful();

    Bus::assertDispatched(SendNotificationCampaignJob::class);
    expect($campaign->fresh()->state)->toBe(CampaignStateEnum::Queued);
});

it('leaves a future campaign alone', function (): void {
    Bus::fake();

    $campaign = NotificationCampaign::factory()->scheduled(now()->addDay()->toDateTimeString())->create();

    artisan('push:dispatch-due')->assertSuccessful();

    Bus::assertNotDispatched(SendNotificationCampaignJob::class);
    expect($campaign->fresh()->state)->toBe(CampaignStateEnum::Scheduled);
});

it('never dispatches the same campaign twice', function (): void {
    Bus::fake();

    NotificationCampaign::factory()->due()->create();

    artisan('push:dispatch-due')->assertSuccessful();
    artisan('push:dispatch-due')->assertSuccessful();

    Bus::assertDispatchedTimes(SendNotificationCampaignJob::class, 1);
});

it('ignores drafts', function (): void {
    Bus::fake();

    NotificationCampaign::factory()->create(['state' => CampaignStateEnum::Draft, 'scheduled_at' => now()->subHour()]);

    artisan('push:dispatch-due')->assertSuccessful();

    Bus::assertNotDispatched(SendNotificationCampaignJob::class);
});
