<?php

declare(strict_types=1);

use App\Models\CampaignChannelDelivery;
use App\Models\NotificationCampaign;
use App\Models\User;
use App\Support\Privacy\UserEraser;

// Everything on a delivery row is an aggregate counter except `failure_reason`,
// which is free text copied from the provider — and a bounce routinely quotes the
// address it refused.

it('removes an erased address quoted in a delivery failure', function (): void {
    $user = User::factory()->create(['email' => 'leaver@example.com']);
    $campaign = NotificationCampaign::factory()->create();

    $delivery = CampaignChannelDelivery::query()->create([
        'campaign_id' => $campaign->id,
        'channel' => 'mail',
        'state' => App\Enums\CampaignStateEnum::Failed,
        'failure_reason' => '550 5.1.1 <leaver@example.com>: Recipient address rejected',
    ]);

    app(UserEraser::class)->erase($user);

    // Redacted in place: the diagnostic is what makes the row worth keeping.
    expect($delivery->refresh()->failure_reason)
        ->toBe('550 5.1.1 <[erased]>: Recipient address rejected');
});

it('leaves an unrelated delivery failure alone', function (): void {
    $user = User::factory()->create(['email' => 'leaver@example.com']);
    $campaign = NotificationCampaign::factory()->create();

    $delivery = CampaignChannelDelivery::query()->create([
        'campaign_id' => $campaign->id,
        'channel' => 'mail',
        'state' => App\Enums\CampaignStateEnum::Failed,
        'failure_reason' => '550 5.1.1 <someone.else@example.com>: Recipient address rejected',
    ]);

    app(UserEraser::class)->erase($user);

    expect($delivery->refresh()->failure_reason)->toContain('someone.else@example.com');
});

it('keeps the delivery counters, which are a business record', function (): void {
    $user = User::factory()->create(['email' => 'leaver@example.com']);
    $campaign = NotificationCampaign::factory()->create();

    $delivery = CampaignChannelDelivery::query()->create([
        'campaign_id' => $campaign->id,
        'channel' => 'mail',
        'state' => App\Enums\CampaignStateEnum::Failed,
        'failure_reason' => 'rejected leaver@example.com',
    ]);

    app(UserEraser::class)->erase($user);

    expect(CampaignChannelDelivery::query()->whereKey($delivery->id)->exists())->toBeTrue();
});

it('keeps other recipients and diagnostics in a multi-recipient failure', function (): void {
    $alice = User::factory()->create(['email' => 'alice@example.com']);
    $campaign = NotificationCampaign::factory()->create();

    // One row per campaign x channel — it is an aggregate over the whole
    // audience, not a per-recipient record.
    $delivery = CampaignChannelDelivery::query()->create([
        'campaign_id' => $campaign->id,
        'channel' => 'mail',
        'state' => App\Enums\CampaignStateEnum::Failed,
        'failure_reason' => '550 rejected: alice@example.com, bob@example.com (SPF fail on relay 10.2.0.4)',
    ]);

    app(UserEraser::class)->erase($alice);

    $reason = $delivery->refresh()->failure_reason;

    expect($reason)->not->toContain('alice@example.com')
        ->and($reason)->toContain('bob@example.com')
        ->and($reason)->toContain('SPF fail on relay 10.2.0.4');
});

it('does not wipe a failure naming a different, longer address', function (): void {
    $dan = User::factory()->create(['email' => 'dan@example.com']);
    $campaign = NotificationCampaign::factory()->create();

    $delivery = CampaignChannelDelivery::query()->create([
        'campaign_id' => $campaign->id,
        'channel' => 'mail',
        'state' => App\Enums\CampaignStateEnum::Failed,
        'failure_reason' => '550 mailbox unavailable: jordan@example.com',
    ]);

    app(UserEraser::class)->erase($dan);

    expect($delivery->refresh()->failure_reason)->toContain('jordan@example.com');
});

it('redacts an address that ends the diagnostic sentence', function (): void {
    $user = User::factory()->create(['email' => 'leaver@example.com']);
    $campaign = NotificationCampaign::factory()->create();

    // Every SMTP diagnostic ends like this.
    $delivery = CampaignChannelDelivery::query()->create([
        'campaign_id' => $campaign->id,
        'channel' => 'mail',
        'state' => App\Enums\CampaignStateEnum::Failed,
        'failure_reason' => '550 5.1.1 Recipient address rejected: leaver@example.com.',
    ]);

    app(UserEraser::class)->erase($user);

    expect($delivery->refresh()->failure_reason)->not->toContain('leaver@example.com');
});

it('still refuses to match a longer address that merely ends the same way', function (): void {
    $user = User::factory()->create(['email' => 'leaver@example.com']);
    $campaign = NotificationCampaign::factory()->create();

    $delivery = CampaignChannelDelivery::query()->create([
        'campaign_id' => $campaign->id,
        'channel' => 'mail',
        'state' => App\Enums\CampaignStateEnum::Failed,
        'failure_reason' => 'rejected: alice.leaver@example.com.',
    ]);

    app(UserEraser::class)->erase($user);

    expect($delivery->refresh()->failure_reason)->toContain('alice.leaver@example.com');
});
