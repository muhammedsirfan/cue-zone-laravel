<?php

declare(strict_types=1);

use App\Contracts\SmsTransport;
use App\Enums\CampaignAudienceEnum;
use App\Enums\CampaignChannelEnum;
use App\Enums\NotificationCategoryEnum;
use App\Models\Customer;
use App\Models\CustomerNotificationPreference;
use App\Models\NotificationCampaign;
use App\Models\User;
use App\Rules\CampaignLink;
use App\Support\Fcm\PushMessage;
use App\Support\Notifications\Channels\FcmCampaignChannel;
use App\Support\Notifications\CustomerCampaignAudience;
use App\Support\ProductionConfigCheck;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Route;
use OwenIt\Auditing\Models\Audit;
use Tests\Fixtures\ArrayCustomerSmsNumbers;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\post;

it('lets the built-in push keys win over custom data', function (): void {
    $message = new PushMessage(
        title: 'Real',
        body: 'Body',
        actionUrl: '/orders/1',
        data: ['link' => 'https://evil.example.org', 'title' => 'Fake', 'extra' => 'kept'],
        tag: 'campaign-1',
    );

    $payload = $message->toDataPayload();

    expect($payload['link'])->toBe('/orders/1')
        ->and($payload['title'])->toBe('Real')
        ->and($payload['extra'])->toBe('kept');
});

it('refuses a reserved key in the custom push data', function (string $key): void {
    Bus::fake();
    actingAsAdmin();

    post(route('admin.notifications.store'), [
        'channels' => ['fcm'],
        'category' => 'marketing',
        'title' => 'T',
        'body' => 'B',
        'audience' => 'filters',
        'schedule' => false,
        'content' => ['fcm' => ['data' => [['key' => $key, 'value' => 'x']]]],
    ])->assertSessionHasErrors('content.fcm.data.0.key');

    expect(NotificationCampaign::query()->count())->toBe(0);
})->with(['link', 'LINK', ' title ', 'body', 'image', 'sound']);

it('allows only the app\'s own link forms', function (string $link): void {
    config([
        'campaigns.app_link_hosts' => ['app.example.com'],
        'campaigns.app_link_schemes' => ['myapp'],
    ]);

    expect(CampaignLink::allows($link))->toBeFalse();
})->with([
    'intent' => ['intent://scan/#Intent;scheme=zxing;end'],
    'chrome' => ['googlechrome://evil.example.org'],
    'safari' => ['x-safari-https://evil.example.org'],
    'ftp' => ['ftp://evil.example.org/x'],
    'wss' => ['wss://evil.example.org'],
    'custom scheme not listed' => ['otherapp://orders/1'],
    'listed scheme without authority' => ['myapp:orders/1'],
    'https non-default port' => ['https://app.example.com:8443/x'],
    'https userinfo trick' => ['https://app.example.com@evil.example.org/x'],
    'upper-case other scheme' => ['INTENT://x'],
]);

it('allows a listed scheme and an https link to a listed host', function (string $link): void {
    config([
        'campaigns.app_link_hosts' => ['app.example.com'],
        'campaigns.app_link_schemes' => ['myapp'],
    ]);

    expect(CampaignLink::allows($link))->toBeTrue();
})->with(['myapp://orders/1', 'MYAPP://orders/1', 'https://app.example.com/x', 'https://app.example.com:443/x']);

it('allows no deep-link scheme until the project names one', function (): void {
    expect(config('campaigns.app_link_schemes'))->toBe([])
        ->and(CampaignLink::allows('myapp://orders/1'))->toBeFalse();
});

it('limits the customer lookup to super-admins, with a real term', function (): void {
    Customer::factory()->create(['name' => 'Findable Person']);

    // May write campaigns, but is not a super-admin.
    $staff = User::factory()->create();
    $staff->givePermissionTo(Spatie\Permission\Models\Permission::findOrCreate(
        App\Enums\FoundationEntity::Notifications->key(App\Enums\ActionEnum::Create),
        'web',
    ));
    actingAs($staff);
    getJson(route('admin.notifications.customers', ['q' => 'Findable']))->assertForbidden();

    actingAs(User::factory()->superAdmin()->create());
    getJson(route('admin.notifications.customers', ['q' => 'F']))->assertOk()->assertExactJson([]);
    getJson(route('admin.notifications.customers', ['q' => '  ']))->assertOk()->assertExactJson([]);
});

it('treats % and _ in the customer lookup as text, not wildcards', function (): void {
    Customer::factory()->create(['name' => 'Alpha One']);
    Customer::factory()->create(['name' => 'Beta Two']);
    actingAs(User::factory()->superAdmin()->create());

    getJson(route('admin.notifications.customers', ['q' => '%%']))->assertOk()->assertExactJson([]);
    getJson(route('admin.notifications.customers', ['q' => '__']))->assertOk()->assertExactJson([]);
});

it('masks emails, leaves out blocked customers and audits the lookup without the term', function (): void {
    Customer::factory()->create(['name' => 'Visible Vera', 'email' => 'vera@example.com']);
    Customer::factory()->inactive()->create(['name' => 'Visible Blocked']);
    $admin = User::factory()->superAdmin()->create();
    actingAs($admin);

    $response = getJson(route('admin.notifications.customers', ['q' => 'Visible']))->assertOk();

    $response->assertJsonCount(1)->assertJsonPath('0.email', 'v***@example.com');
    expect($response->getContent())->not->toContain('vera@example.com');

    $audit = Audit::query()->where('event', 'campaign.customer_lookup')->sole();

    expect($audit->user_id)->toBe($admin->id)
        ->and($audit->new_values)->toBe(['term_length' => 7, 'results' => 1])
        ->and(json_encode($audit->new_values))->not->toContain('Visible');
});

it('refuses Security and Account for every customer, but allows them for a named list', function (string $category): void {
    Bus::fake();
    actingAsAdmin();
    $customer = Customer::factory()->create();

    post(route('admin.notifications.store'), [
        'channels' => ['fcm'],
        'category' => $category,
        'title' => 'T',
        'body' => 'B',
        'audience' => CampaignAudienceEnum::Customers->value,
        'schedule' => false,
    ])->assertSessionHasErrors('category');

    post(route('admin.notifications.store'), [
        'channels' => ['fcm'],
        'category' => $category,
        'title' => 'T',
        'body' => 'B',
        'audience' => CampaignAudienceEnum::CustomerList->value,
        'filters' => ['customer_uuids' => [$customer->uuid]],
        'schedule' => false,
    ])->assertSessionHasNoErrors();
})->with(['security', 'account']);

it('refuses SMS for Security, even to a named customer', function (): void {
    actingAsAdmin();
    $customer = Customer::factory()->create();

    post(route('admin.notifications.store'), [
        'channels' => ['sms'],
        'category' => 'security',
        'title' => 'T',
        'body' => 'B',
        'audience' => CampaignAudienceEnum::CustomerList->value,
        'filters' => ['customer_uuids' => [$customer->uuid]],
        'schedule' => false,
    ])->assertSessionHasErrors('channels');

    expect(NotificationCategoryEnum::Security->supportsChannel(CampaignChannelEnum::Sms))->toBeFalse();
});

it('answers 422, not 500, to a bad date or a non-string sms body', function (array $overrides, string $field): void {
    config(['sms.driver' => 'fake']);
    app()->forgetInstance(SmsTransport::class);
    ArrayCustomerSmsNumbers::bind();
    actingAsAdmin();

    post(route('admin.notifications.store'), [
        'channels' => ['sms'],
        'category' => 'marketing',
        'title' => 'T',
        'body' => 'B',
        'audience' => CampaignAudienceEnum::Customers->value,
        'schedule' => false,
        ...$overrides,
    ])->assertSessionHasErrors($field)->assertStatus(302);
})->with([
    'bad scheduled_at' => [['schedule' => true, 'scheduled_at' => 'not a date'], 'scheduled_at'],
    'array sms body' => [['content' => ['sms' => ['body' => ['x']]]], 'content.sms.body'],
    'array body' => [['body' => ['x']], 'body'],
]);

it('reaches nobody once the campaign\'s author lost the right to write campaigns', function (): void {
    $customer = Customer::factory()->create();
    CustomerNotificationPreference::factory()->create([
        'customer_id' => $customer->id,
        'channel' => CampaignChannelEnum::Database,
        'category' => NotificationCategoryEnum::Marketing,
        'enabled' => true,
    ]);

    $count = fn (User $author): int => CustomerCampaignAudience::fromCampaign(
        NotificationCampaign::factory()
            ->channels([CampaignChannelEnum::Database])
            ->create(['audience' => CampaignAudienceEnum::Customers, 'filters' => [], 'created_by' => $author->id])
            ->load('creator'),
    )->count(CampaignChannelEnum::Database, NotificationCategoryEnum::Marketing);

    expect($count(User::factory()->superAdmin()->create()))->toBe(1)
        ->and($count(User::factory()->create()))->toBe(0);

    $gone = User::factory()->superAdmin()->create();
    $gone->delete();

    expect($count($gone))->toBe(0);
});

it('sends a topic campaign only while its author may still write campaigns', function (CampaignAudienceEnum $audience): void {
    fakeMessaging();

    $send = fn (User $author): int => app(FcmCampaignChannel::class)->send(
        NotificationCampaign::factory()
            ->channels([CampaignChannelEnum::Fcm])
            ->create([
                'audience' => $audience,
                'topic' => $audience->topicFor(NotificationCategoryEnum::Marketing),
                'category' => NotificationCategoryEnum::Marketing,
                'created_by' => $author->id,
            ])
            ->load('creator'),
        fn (): null => null,
    )->sent;

    $topicSends = fn (): int => count(app(Kreait\Firebase\Contract\Messaging::class)->topicSends);

    $send(User::factory()->create());
    expect($topicSends())->toBe(0);

    $gone = User::factory()->superAdmin()->create();
    $gone->delete();
    $send($gone);
    expect($topicSends())->toBe(0);

    $send(User::factory()->superAdmin()->create());
    expect($topicSends())->toBe(1);
})->with([CampaignAudienceEnum::Topic, CampaignAudienceEnum::CustomerTopic]);

it('refuses a zero SMS cap in production once customers have phone numbers', function (): void {
    config([
        'app.debug' => false,
        'app.key' => 'base64:'.base64_encode(str_repeat('k', 32)),
        'app.url' => 'https://example.com',
        'mail.default' => 'smtp',
        'session.secure' => true,
        'proxies.trusted' => [],
        'app.previous_keys' => [],
        'cache.default' => 'redis',
        'sms.driver' => 'gateway',
        'sms.drivers' => [...config('sms.drivers'), 'gateway' => Tests\Fixtures\GatewaySmsTransport::class],
    ]);
    app()->forgetInstance(SmsTransport::class);
    expect(config('sms.campaign_daily_cap'))->toBeGreaterThan(0);

    config(['sms.campaign_daily_cap' => 0]);
    expect(ProductionConfigCheck::problems())->toBe([]);

    ArrayCustomerSmsNumbers::bind();
    expect(implode(' ', ProductionConfigCheck::problems()))->toContain('SMS_CAMPAIGN_DAILY_CAP');

    ArrayCustomerSmsNumbers::bind();
    config(['sms.campaign_daily_cap' => 100]);
    expect(ProductionConfigCheck::problems())->toBe([]);
});

it('signs every unsubscribe route, and lets only the POSTs skip the CSRF check', function (): void {
    $routes = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route): bool => str_starts_with($route->uri(), 'notifications/unsubscribe'));

    expect($routes)->not->toBeEmpty();

    foreach ($routes as $route) {
        expect($route->gatherMiddleware())->toContain('signed');

        $skipsCsrf = in_array(PreventRequestForgery::class, $route->excludedMiddleware(), true);

        expect($skipsCsrf)->toBe(in_array('POST', $route->methods(), true));
    }
});
