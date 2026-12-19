<?php

declare(strict_types=1);

use App\Contracts\SmsTransport;
use App\Enums\CampaignAudienceEnum;
use App\Enums\CampaignChannelEnum;
use App\Enums\NotificationCategoryEnum;
use App\Jobs\SendNotificationCampaignJob;
use App\Models\Customer;
use App\Models\CustomerNotificationPreference;
use App\Models\NotificationCampaign;
use App\Rules\CampaignLink;
use Illuminate\Support\Facades\Bus;
use Tests\Fixtures\ArrayCustomerSmsNumbers;

use function Pest\Laravel\getJson;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function customerPayload(array $overrides = []): array
{
    return [
        'channels' => [CampaignChannelEnum::Fcm->value],
        'category' => NotificationCategoryEnum::Marketing->value,
        'title' => 'Sale',
        'body' => 'Everything is half price.',
        'audience' => CampaignAudienceEnum::Customers->value,
        'schedule' => false,
        ...$overrides,
    ];
}

it('accepts push, email, sms and in-app for a customer audience', function (): void {
    Bus::fake();
    actingAsAdmin();

    post(route('admin.notifications.store'), customerPayload([
        'channels' => ['fcm', 'mail', 'sms', 'database'],
        'content' => ['mail' => ['subject' => 'Sale']],
    ]))->assertSessionHasNoErrors();

    expect(NotificationCampaign::query()->sole()->audience)->toBe(CampaignAudienceEnum::Customers);
    Bus::assertDispatched(SendNotificationCampaignJob::class);
});

it('refuses sms on a staff audience and on a topic', function (string $audience): void {
    Bus::fake();
    actingAsAdmin();

    post(route('admin.notifications.store'), customerPayload([
        'audience' => $audience,
        'channels' => ['sms'],
    ]))->assertSessionHasErrors('channels');

    expect(NotificationCampaign::query()->count())->toBe(0);
})->with(['filters', 'topic']);

it('refuses email for a service message to customers, as for staff', function (): void {
    actingAsAdmin();

    post(route('admin.notifications.store'), customerPayload([
        'category' => NotificationCategoryEnum::Service->value,
        'channels' => ['mail'],
    ]))->assertSessionHasErrors('channels');
});

it('requires customers for a specific-customers audience and stores their uuids', function (): void {
    Bus::fake();
    actingAsAdmin();

    post(route('admin.notifications.store'), customerPayload([
        'audience' => CampaignAudienceEnum::CustomerList->value,
    ]))->assertSessionHasErrors('filters.customer_uuids');

    $customer = Customer::factory()->create();
    post(route('admin.notifications.store'), customerPayload([
        'audience' => CampaignAudienceEnum::CustomerList->value,
        'filters' => ['customer_uuids' => [$customer->uuid], 'roles' => ['stale']],
    ]))->assertSessionHasNoErrors();

    expect(NotificationCampaign::query()->sole()->filters)->toBe(['customer_uuids' => [$customer->uuid]]);
});

it('holds a customer campaign\'s links to the app', function (string $link, bool $valid): void {
    config(['campaigns.app_link_hosts' => ['app.example.com'], 'campaigns.app_link_schemes' => ['myapp']]);

    expect(CampaignLink::allows($link))->toBe($valid);
})->with([
    'path' => ['/orders/12', true],
    'deep link' => ['myapp://orders/12', true],
    'allowed https host' => ['https://app.example.com/x', true],
    'other https host' => ['https://evil.example.org/x', false],
    'http' => ['http://app.example.com/x', false],
    'protocol relative' => ['//evil.example.org', false],
    'javascript' => ['javascript:alert(1)', false],
    'data' => ['data://text/html;base64,AAAA', false],
    'bare word' => ['orders', false],
    'with space' => ['/a b', false],
]);

it('applies the link rule to customer campaigns only', function (): void {
    Bus::fake();
    actingAsAdmin();

    post(route('admin.notifications.store'), customerPayload([
        'content' => ['fcm' => ['action_url' => 'https://evil.example.org']],
    ]))->assertSessionHasErrors('content.fcm.action_url');

    post(route('admin.notifications.store'), customerPayload([
        'audience' => CampaignAudienceEnum::Filters->value,
        'content' => ['fcm' => ['action_url' => 'https://anywhere.example.org']],
    ]))->assertSessionHasNoErrors();
});

it('holds a customer topic link to the allow-list', function (): void {
    Bus::fake();
    actingAsAdmin();

    post(route('admin.notifications.store'), customerPayload([
        'audience' => CampaignAudienceEnum::CustomerTopic->value,
        'content' => ['fcm' => ['action_url' => 'https://evil.example.org']],
    ]))->assertSessionHasErrors('content.fcm.action_url');
});

it('refuses account and email for a customer topic', function (array $overrides, string $field): void {
    Bus::fake();
    actingAsAdmin();

    post(route('admin.notifications.store'), customerPayload([
        'audience' => CampaignAudienceEnum::CustomerTopic->value,
        ...$overrides,
    ]))->assertSessionHasErrors($field);

    expect(NotificationCampaign::query()->count())->toBe(0);
})->with([
    'account' => [['category' => NotificationCategoryEnum::Account->value], 'category'],
    'email' => [['channels' => ['fcm', 'mail']], 'channels'],
]);

it('previews a customer audience with the sms estimate', function (): void {
    config(['sms.driver' => 'fake', 'sms.campaign_daily_cap' => 0, 'campaigns.sms.opt_out_line' => false]);
    app()->forgetInstance(SmsTransport::class);
    $numbers = ArrayCustomerSmsNumbers::bind();
    actingAsAdmin();

    foreach ([1, 2] as $n) {
        $customer = Customer::factory()->create();
        CustomerNotificationPreference::factory()->create([
            'customer_id' => $customer->id,
            'channel' => CampaignChannelEnum::Sms,
            'category' => NotificationCategoryEnum::Marketing,
            'enabled' => true,
        ]);
        $numbers->give($customer, "+1555010{$n}");
    }

    postJson(route('admin.notifications.preview'), [
        'audience' => CampaignAudienceEnum::Customers->value,
        'category' => NotificationCategoryEnum::Marketing->value,
        'channels' => ['sms'],
        'body' => str_repeat('a', 161),
    ])->assertOk()->assertJson([
        'countable' => true,
        'users' => 2,
        'channels' => ['sms' => 2],
        'sms' => ['recipients' => 2, 'segments' => 2, 'total_segments' => 4, 'refusal' => null],
    ]);
});

it('refreshes the estimate for the schedule day, and the server refuses what the dialog would disable', function (): void {
    config(['sms.driver' => 'fake', 'sms.campaign_daily_cap' => 1, 'campaigns.sms.opt_out_line' => false]);
    app()->forgetInstance(SmsTransport::class);
    $numbers = ArrayCustomerSmsNumbers::bind();
    actingAsAdmin();

    foreach ([1, 2] as $n) {
        $customer = Customer::factory()->create();
        CustomerNotificationPreference::factory()->create([
            'customer_id' => $customer->id,
            'channel' => CampaignChannelEnum::Sms,
            'category' => NotificationCategoryEnum::Marketing,
            'enabled' => true,
        ]);
        $numbers->give($customer, "+1555010{$n}");
    }

    $scheduledAt = now()->addDays(3)->toIso8601String();

    postJson(route('admin.notifications.preview'), [
        'audience' => CampaignAudienceEnum::Customers->value,
        'category' => NotificationCategoryEnum::Marketing->value,
        'channels' => ['sms'],
        'body' => 'Hello',
        'schedule' => true,
        'scheduled_at' => $scheduledAt,
    ])->assertOk()->assertJsonPath('sms.refusal', 'daily_cap')
        ->assertJsonPath('sms.send_day', App\Support\DisplayTime::local(Carbon\CarbonImmutable::parse($scheduledAt))->toDateString());

    post(route('admin.notifications.store'), customerPayload(['channels' => ['sms']]))
        ->assertSessionHasErrors('channels');
    expect(NotificationCampaign::query()->count())->toBe(0);
});

it('gives no sms estimate when sms is not chosen, and none for staff audiences', function (): void {
    actingAsAdmin();

    postJson(route('admin.notifications.preview'), [
        'audience' => CampaignAudienceEnum::Customers->value,
        'category' => NotificationCategoryEnum::Marketing->value,
        'channels' => ['fcm'],
    ])->assertOk()->assertJsonPath('sms', null);

    postJson(route('admin.notifications.preview'), [
        'audience' => CampaignAudienceEnum::Filters->value,
        'category' => NotificationCategoryEnum::Marketing->value,
        'channels' => ['fcm', 'sms'],
    ])->assertOk()->assertJsonPath('sms', null)->assertJsonPath('channels.sms', 0);
});

it('looks customers up for the specific-customers picker', function (): void {
    test()->actingAs(App\Models\User::factory()->superAdmin()->create());
    Customer::factory()->create(['name' => 'Zed Findable']);
    Customer::factory()->create(['name' => 'Someone Else']);

    getJson(route('admin.notifications.customers', ['q' => 'Findable']))
        ->assertOk()
        ->assertJsonCount(1)
        ->assertJsonPath('0.name', 'Zed Findable');
});

it('sends a customer topic campaign to the customer topic and never the staff one', function (): void {
    fakeMessaging();
    actingAsAdmin();

    post(route('admin.notifications.store'), customerPayload([
        'audience' => CampaignAudienceEnum::CustomerTopic->value,
    ]))->assertSessionHasNoErrors();

    $campaign = NotificationCampaign::query()->sole();

    expect($campaign->audience)->toBe(CampaignAudienceEnum::CustomerTopic)
        ->and($campaign->topic)->toBe('customer.marketing');

    $sent = app(Kreait\Firebase\Contract\Messaging::class)->topicSends;

    expect($sent)->toHaveCount(1)
        ->and(json_encode($sent[0]))->toContain('customer.marketing')
        ->and(json_encode($sent[0]))->not->toContain('category-marketing');
});

it('refuses a customer topic for service, sms and in-app', function (array $overrides, string $field): void {
    Bus::fake();
    actingAsAdmin();

    post(route('admin.notifications.store'), customerPayload([
        'audience' => CampaignAudienceEnum::CustomerTopic->value,
        ...$overrides,
    ]))->assertSessionHasErrors($field);

    expect(NotificationCampaign::query()->count())->toBe(0);
})->with([
    'service' => [['category' => NotificationCategoryEnum::Service->value], 'category'],
    'sms' => [['channels' => ['sms']], 'channels'],
    'in-app' => [['channels' => ['database']], 'channels'],
]);

it('keeps the staff topic on the staff category topic', function (): void {
    Bus::fake();
    actingAsAdmin();

    post(route('admin.notifications.store'), customerPayload([
        'audience' => CampaignAudienceEnum::Topic->value,
    ]))->assertSessionHasNoErrors();

    expect(NotificationCampaign::query()->sole()->topic)->toBe('category-marketing');
});
