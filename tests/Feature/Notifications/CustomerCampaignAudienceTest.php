<?php

declare(strict_types=1);

use App\Enums\CampaignAudienceEnum;
use App\Enums\CampaignChannelEnum;
use App\Enums\DevicePlatformEnum;
use App\Enums\NotificationCategoryEnum;
use App\Jobs\SendNotificationCampaignJob;
use App\Models\Customer;
use App\Models\CustomerDevice;
use App\Models\CustomerNotificationPreference;
use App\Models\NotificationCampaign;
use App\Models\User;
use App\Models\UserDevice;
use App\Support\Notifications\CampaignAudience;
use App\Support\Notifications\CustomerCampaignAudience;

function consenting(CampaignChannelEnum $channel, NotificationCategoryEnum $category = NotificationCategoryEnum::Marketing, array $attributes = []): Customer
{
    $customer = Customer::factory()->create($attributes);
    CustomerNotificationPreference::factory()->create([
        'customer_id' => $customer->id,
        'channel' => $channel,
        'category' => $category,
        'enabled' => true,
    ]);

    return $customer;
}

function customerCampaign(CampaignAudienceEnum $audience, array $filters = [], CampaignChannelEnum $channel = CampaignChannelEnum::Database): NotificationCampaign
{
    return NotificationCampaign::factory()->channels([$channel])->create(['audience' => $audience, 'filters' => $filters]);
}

it('reaches only customers who consented to marketing', function (): void {
    $yes = consenting(CampaignChannelEnum::Database);
    Customer::factory()->create();
    CustomerNotificationPreference::factory()->create([
        'customer_id' => Customer::factory()->create()->id,
        'channel' => CampaignChannelEnum::Database,
        'category' => NotificationCategoryEnum::Marketing,
        'enabled' => false,
    ]);

    $ids = CustomerCampaignAudience::fromCampaign(customerCampaign(CampaignAudienceEnum::Customers))
        ->query(CampaignChannelEnum::Database, NotificationCategoryEnum::Marketing)
        ->pluck('id')->all();

    expect($ids)->toBe([$yes->id]);
});

it('leaves out blocked and erased customers', function (): void {
    $blocked = consenting(CampaignChannelEnum::Database, attributes: ['status' => 0]);
    $erased = consenting(CampaignChannelEnum::Database, attributes: ['erased_at' => now()]);
    $ok = consenting(CampaignChannelEnum::Database);

    $ids = CustomerCampaignAudience::fromCampaign(customerCampaign(CampaignAudienceEnum::Customers))
        ->query(CampaignChannelEnum::Database, NotificationCategoryEnum::Marketing)
        ->pluck('id')->all();

    expect($ids)->toBe([$ok->id])->not->toContain($blocked->id, $erased->id);
});

it('filters by locale, treating a missing locale as the app default', function (): void {
    config(['app.default_locale' => 'en']);
    $ar = consenting(CampaignChannelEnum::Database, attributes: ['locale' => 'ar']);
    $none = consenting(CampaignChannelEnum::Database, attributes: ['locale' => null]);

    $query = fn (array $locales) => CustomerCampaignAudience::fromCampaign(customerCampaign(CampaignAudienceEnum::Customers, ['locales' => $locales]))
        ->query(CampaignChannelEnum::Database, NotificationCategoryEnum::Marketing)->pluck('id')->all();

    expect($query(['ar']))->toBe([$ar->id])
        ->and($query(['en']))->toBe([$none->id]);
});

it('resolves specific customers by uuid and still requires consent', function (): void {
    $picked = consenting(CampaignChannelEnum::Database);
    $notPicked = consenting(CampaignChannelEnum::Database);
    $noConsent = Customer::factory()->create();

    $ids = CustomerCampaignAudience::fromCampaign(customerCampaign(
        CampaignAudienceEnum::CustomerList,
        ['customer_uuids' => [$picked->uuid, $noConsent->uuid]],
    ))->query(CampaignChannelEnum::Database, NotificationCategoryEnum::Marketing)->pluck('id')->all();

    expect($ids)->toBe([$picked->id])->not->toContain($notPicked->id);
});

it('needs a pushable device for push, and filters devices by platform', function (): void {
    $android = consenting(CampaignChannelEnum::Fcm);
    CustomerDevice::factory()->android()->create(['customer_id' => $android->id]);
    $ios = consenting(CampaignChannelEnum::Fcm);
    CustomerDevice::factory()->ios()->create(['customer_id' => $ios->id]);
    consenting(CampaignChannelEnum::Fcm);

    $count = fn (array $filters) => app(App\Support\Notifications\Channels\FcmCampaignChannel::class)
        ->reachableCount(customerCampaign(CampaignAudienceEnum::Customers, $filters, CampaignChannelEnum::Fcm));

    expect($count([]))->toBe(2)
        ->and($count(['platforms' => [DevicePlatformEnum::Ios->value]]))->toBe(1);
});

it('never lets a staff audience resolve a customer, or a customer audience a user', function (): void {
    consenting(CampaignChannelEnum::Database, NotificationCategoryEnum::Account);
    User::factory()->create();

    $staff = customerCampaign(CampaignAudienceEnum::Filters);

    expect(CustomerCampaignAudience::fromCampaign($staff)->count(CampaignChannelEnum::Database, NotificationCategoryEnum::Account))->toBe(0)
        ->and(CampaignAudience::fromArray([])->userCount(CampaignChannelEnum::Database, NotificationCategoryEnum::Account))->toBeGreaterThan(0);
});

it('delivers a customer campaign to customers only, never to staff devices', function (): void {
    fakeMessaging();
    $customer = consenting(CampaignChannelEnum::Fcm);
    CustomerDevice::factory()->create(['customer_id' => $customer->id, 'token' => 'customer-token']);
    UserDevice::factory()->create(['token' => 'staff-token']);

    $seen = [];
    fakeMessaging(function (string $token) use (&$seen): Kreait\Firebase\Messaging\SendReport {
        $seen[] = $token;

        return tokenDelivered($token);
    });

    SendNotificationCampaignJob::dispatchSync(customerCampaign(CampaignAudienceEnum::Customers, [], CampaignChannelEnum::Fcm));

    expect($seen)->toBe(['customer-token']);
});

it('refuses a topic campaign on the customer inbox and sms is customers-only', function (): void {
    expect(CampaignAudienceEnum::Topic->offersChannel(CampaignChannelEnum::Database))->toBeFalse()
        ->and(CampaignAudienceEnum::Filters->offersChannel(CampaignChannelEnum::Sms))->toBeFalse()
        ->and(CampaignAudienceEnum::Topic->offersChannel(CampaignChannelEnum::Sms))->toBeFalse()
        ->and(CampaignAudienceEnum::Customers->offersChannel(CampaignChannelEnum::Sms))->toBeTrue();
});
