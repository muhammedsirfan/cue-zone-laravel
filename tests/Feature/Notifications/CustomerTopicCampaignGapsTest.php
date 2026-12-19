<?php

declare(strict_types=1);

use App\Enums\CampaignAudienceEnum;
use App\Enums\CampaignChannelEnum;
use App\Enums\CampaignStateEnum;
use App\Enums\NotificationCategoryEnum;
use App\Jobs\SendNotificationCampaignJob;
use App\Models\CampaignChannelDelivery;
use App\Models\Customer;
use App\Models\CustomerNotificationPreference;
use App\Models\NotificationCampaign;
use App\Models\User;
use App\Support\Notifications\Channels\DatabaseCampaignChannel;
use App\Support\Notifications\Channels\FcmCampaignChannel;
use App\Support\Notifications\Channels\MailCampaignChannel;
use App\Support\Notifications\Channels\SmsCampaignChannel;
use App\Support\Notifications\ChannelStoppedSending;
use Illuminate\Support\Facades\Bus;
use Tests\Fixtures\ArrayCustomerSmsNumbers;

use function Pest\Laravel\artisan;
use function Pest\Laravel\post;

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function topicGapPayload(array $overrides = []): array
{
    return [
        'channels' => [CampaignChannelEnum::Fcm->value],
        'category' => NotificationCategoryEnum::Marketing->value,
        'title' => 'Sale',
        'body' => 'Everything is half price.',
        'audience' => CampaignAudienceEnum::CustomerTopic->value,
        'schedule' => false,
        ...$overrides,
    ];
}

it('refuses unsafe links on a customer topic and accepts an allowed host', function (string $link, bool $allowed): void {
    Bus::fake();
    actingAsAdmin();
    config([
        'campaigns.app_link_hosts' => ['app.example.com'],
        'campaigns.app_link_schemes' => ['myapp'],
    ]);

    $response = post(route('admin.notifications.store'), topicGapPayload([
        'content' => ['fcm' => ['action_url' => $link]],
    ]));

    if ($allowed) {
        $response->assertSessionHasNoErrors();
        expect(NotificationCampaign::query()->count())->toBe(1);
    } else {
        $response->assertSessionHasErrors('content.fcm.action_url');
        expect(NotificationCampaign::query()->count())->toBe(0);
    }
})->with([
    'javascript' => ['javascript:alert(1)', false],
    'javascript mixed case' => ['JaVaScRiPt:alert(1)', false],
    'intent' => ['intent://scan/#Intent;scheme=zxing;end', false],
    'external https' => ['https://evil.example.org/x', false],
    'protocol relative' => ['//evil.example.org', false],
    'allowed host' => ['https://app.example.com/sale', true],
    'in-app path' => ['/orders/1', true],
    'app scheme' => ['myapp://orders/1', true],
]);

it('keeps the staff topic link rule as it was before customer topics', function (): void {
    Bus::fake();
    actingAsAdmin();

    // Before customer topics only a customer audience was held to the allow-list.
    post(route('admin.notifications.store'), topicGapPayload([
        'audience' => CampaignAudienceEnum::Topic->value,
        'content' => ['fcm' => ['action_url' => 'https://evil.example.org/x']],
    ]))->assertSessionHasNoErrors();

    expect(NotificationCampaign::query()->sole())
        ->audience->toBe(CampaignAudienceEnum::Topic)
        ->topic->toBe('category-marketing');
});

it('never crosses staff and customer topics', function (CampaignAudienceEnum $audience, string $expected, string $forbidden): void {
    fakeMessaging();
    actingAsAdmin();

    post(route('admin.notifications.store'), topicGapPayload(['audience' => $audience->value]))
        ->assertSessionHasNoErrors();

    $sent = messagingSpy()->topicSends;
    $json = json_encode($sent);

    expect($sent)->toHaveCount(1)
        ->and($json)->toContain($expected)
        ->and($json)->not->toContain($forbidden)
        ->and(NotificationCampaign::query()->sole()->topic)->toBe($expected);
})->with([
    'staff topic' => [CampaignAudienceEnum::Topic, 'category-marketing', 'customer.'],
    'customer topic' => [CampaignAudienceEnum::CustomerTopic, 'customer.marketing', 'category-'],
]);

it('sends nothing for a scheduled topic campaign whose author was deleted', function (CampaignAudienceEnum $audience): void {
    fakeMessaging();

    $author = User::factory()->superAdmin()->create();
    NotificationCampaign::factory()->due()->channels([CampaignChannelEnum::Fcm])->create([
        'audience' => $audience,
        'topic' => $audience->topicFor(NotificationCategoryEnum::Marketing),
        'category' => NotificationCategoryEnum::Marketing,
        'created_by' => $author->id,
    ]);

    $author->delete();

    artisan('push:dispatch-due')->assertSuccessful();

    expect(messagingSpy()->topicSends)->toBeEmpty();
})->with([CampaignAudienceEnum::Topic, CampaignAudienceEnum::CustomerTopic]);

it('still sends a scheduled customer topic campaign whose author is a super-admin', function (): void {
    fakeMessaging();

    $author = User::factory()->superAdmin()->create();
    NotificationCampaign::factory()->due()->channels([CampaignChannelEnum::Fcm])->create([
        'audience' => CampaignAudienceEnum::CustomerTopic,
        'topic' => 'customer.marketing',
        'category' => NotificationCategoryEnum::Marketing,
        'created_by' => $author->id,
    ]);

    artisan('push:dispatch-due')->assertSuccessful();

    expect(messagingSpy()->topicSends)->toHaveCount(1);
});

it('refuses mail, sms and in-app on a customer topic, whatever the form offered', function (array $channels): void {
    Bus::fake();
    actingAsAdmin();

    post(route('admin.notifications.store'), topicGapPayload([
        'channels' => $channels,
        'content' => ['mail' => ['subject' => 'Sale']],
    ]))->assertSessionHasErrors('channels');

    expect(NotificationCampaign::query()->count())->toBe(0);
    Bus::assertNotDispatched(SendNotificationCampaignJob::class);
})->with([
    'mail only' => [['mail']],
    'sms only' => [['sms']],
    'in-app only' => [['database']],
    'push and sms' => [['fcm', 'sms']],
    'everything' => [['fcm', 'mail', 'sms', 'database']],
]);

it('skips a customer topic campaign on every channel except push, even if one is queued', function (string $channel): void {
    $campaign = NotificationCampaign::factory()->create([
        'audience' => CampaignAudienceEnum::CustomerTopic,
        'topic' => 'customer.marketing',
        'category' => NotificationCategoryEnum::Marketing,
    ]);

    $result = app($channel)->send($campaign, fn (): null => null);

    expect($result->skipped)->toBeTrue()
        ->and($result->sent)->toBe(0);
})->with([MailCampaignChannel::class, SmsCampaignChannel::class, DatabaseCampaignChannel::class]);

it('sends a customer topic once through push', function (): void {
    fakeMessaging();

    $campaign = NotificationCampaign::factory()->channels([CampaignChannelEnum::Fcm])->create([
        'audience' => CampaignAudienceEnum::CustomerTopic,
        'topic' => 'customer.marketing',
        'category' => NotificationCategoryEnum::Marketing,
    ])->load('creator');

    app(FcmCampaignChannel::class)->send($campaign, fn (): null => null);

    expect(messagingSpy()->topicSends)->toHaveCount(1);
});

it('texts nobody twice when a one-customer chunk is retried halfway', function (): void {
    config(['sms.driver' => 'fake', 'sms.daily_cap_per_number' => 5, 'sms.campaign_daily_cap' => 3, 'sms.campaign_chunk_size' => 1, 'campaigns.sms.opt_out_line' => false]);
    app()->forgetInstance(App\Contracts\SmsTransport::class);
    $sms = app(App\Contracts\SmsTransport::class);
    $numbers = ArrayCustomerSmsNumbers::bind();

    foreach (range(1, 5) as $i) {
        $customer = Customer::factory()->create();
        CustomerNotificationPreference::factory()->create([
            'customer_id' => $customer->id,
            'channel' => CampaignChannelEnum::Sms,
            'category' => NotificationCategoryEnum::Marketing,
            'enabled' => true,
        ]);
        $numbers->give($customer, '+1555040'.$i);
    }

    $campaign = NotificationCampaign::factory()->channels([CampaignChannelEnum::Sms])->create([
        'audience' => CampaignAudienceEnum::Customers,
        'filters' => [],
        'body' => 'Big sale today',
    ]);
    $delivery = CampaignChannelDelivery::query()->create([
        'campaign_id' => $campaign->id,
        'channel' => CampaignChannelEnum::Sms->value,
        'state' => CampaignStateEnum::Sending,
    ]);
    $channel = app(SmsCampaignChannel::class);

    // The daily cap stops the first attempt after three texts.
    expect(fn () => $channel->send($campaign, fn (): null => null))->toThrow(ChannelStoppedSending::class);
    expect($sms->sent)->toHaveCount(3);

    // Retried once the cap is gone: the cursor sits after the third customer.
    config(['sms.campaign_daily_cap' => 0]);
    $channel->send($campaign->fresh(), fn (): null => null);

    $recipients = array_column($sms->sent, 'to');

    expect($recipients)->toHaveCount(5)
        ->and(array_unique($recipients))->toHaveCount(5)
        ->and($delivery->fresh()->sent_count)->toBe(5);
});
