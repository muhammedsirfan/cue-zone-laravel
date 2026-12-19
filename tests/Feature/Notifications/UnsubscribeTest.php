<?php

declare(strict_types=1);

use App\Enums\CampaignAudienceEnum;
use App\Enums\CampaignChannelEnum;
use App\Enums\NotificationCategoryEnum;
use App\Jobs\SendNotificationCampaignJob;
use App\Models\Customer;
use App\Models\CustomerNotificationPreference;
use App\Models\NotificationCampaign;
use App\Models\User;
use Illuminate\Support\Facades\URL;

use function Pest\Laravel\get;
use function Pest\Laravel\post;

function customerUnsubscribeUrl(Customer $customer, NotificationCategoryEnum $category = NotificationCategoryEnum::Marketing, CampaignChannelEnum $channel = CampaignChannelEnum::Mail): string
{
    return URL::signedRoute('customer.notifications.unsubscribe', [
        'customer' => $customer->uuid,
        'channel' => $channel->value,
        'category' => $category->value,
    ]);
}

function staffUnsubscribeUrl(User $user, CampaignChannelEnum $channel = CampaignChannelEnum::Mail): string
{
    return URL::signedRoute('notifications.unsubscribe', [
        'user' => $user->uuid,
        'channel' => $channel->value,
        'category' => NotificationCategoryEnum::Marketing->value,
    ]);
}

it('does not opt a customer out on GET, only on POST', function (): void {
    $customer = Customer::factory()->create();
    $url = customerUnsubscribeUrl($customer);

    // A mail scanner or link preview opening the link must change nothing.
    get($url)->assertOk()->assertSeeHtml('<form');
    expect($customer->notificationPreferences()->count())->toBe(0);

    post($url)->assertOk();

    $preference = $customer->notificationPreferences()->sole();
    expect($preference->enabled)->toBeFalse()
        ->and($preference->channel)->toBe(CampaignChannelEnum::Mail)
        ->and($preference->category)->toBe(NotificationCategoryEnum::Marketing);
});

it('does not opt a staff user out on GET, only on POST', function (): void {
    $user = User::factory()->create();
    $url = staffUnsubscribeUrl($user);

    get($url)->assertOk();
    expect($user->notificationPreferences()->count())->toBe(0);

    post($url)->assertOk();
    expect($user->notificationPreferences()->sole()->opted_out_at)->not->toBeNull();
});

it('accepts the one-click POST a mail client sends, without a session or token', function (): void {
    $customer = Customer::factory()->create();

    post(customerUnsubscribeUrl($customer), ['List-Unsubscribe' => 'One-Click'])->assertOk();

    expect($customer->notificationPreferences()->sole()->enabled)->toBeFalse();
});

it('refuses a tampered signature on both verbs', function (): void {
    $customer = Customer::factory()->create();
    $url = customerUnsubscribeUrl($customer).'&tampered=1';

    get($url)->assertForbidden();
    post($url)->assertForbidden();

    expect($customer->notificationPreferences()->count())->toBe(0);
});

it('keeps a blocked customer\'s opt-out', function (): void {
    $customer = Customer::factory()->inactive()->create();

    post(customerUnsubscribeUrl($customer))->assertOk();

    expect($customer->notificationPreferences()->sole()->enabled)->toBeFalse();
});

it('gives an unknown customer the same page and writes nothing', function (): void {
    $customer = Customer::factory()->create();
    $url = customerUnsubscribeUrl($customer);
    $customer->forceDelete();

    post($url)->assertOk();

    expect(CustomerNotificationPreference::query()->count())->toBe(0);
});

it('refuses to unsubscribe from security', function (): void {
    $customer = Customer::factory()->create();

    post(customerUnsubscribeUrl($customer, NotificationCategoryEnum::Security))->assertStatus(422);
});

it('keys the throttle on the subject and channel, and gives bad signatures their own per-IP bucket', function (): void {
    $customer = Customer::factory()->create();
    $other = Customer::factory()->create();
    $url = customerUnsubscribeUrl($customer);

    foreach (range(1, 10) as $attempt) {
        get($url)->assertOk();
    }

    get($url)->assertStatus(429);
    // Another subject, and the same subject on another channel, are unaffected.
    get(customerUnsubscribeUrl($other))->assertOk();
    get(customerUnsubscribeUrl($customer, channel: CampaignChannelEnum::Fcm))->assertOk();

    // Bad signatures exhaust only their own bucket.
    foreach (range(1, 10) as $attempt) {
        get(customerUnsubscribeUrl($other).'&x=1')->assertForbidden();
    }

    get(customerUnsubscribeUrl($other).'&x=1')->assertStatus(429);
    get(customerUnsubscribeUrl($other))->assertOk();
});

it('sends the one-click headers on marketing mail only', function (): void {
    $customer = Customer::factory()->create();
    CustomerNotificationPreference::factory()->create([
        'customer_id' => $customer->id,
        'channel' => CampaignChannelEnum::Mail,
        'category' => NotificationCategoryEnum::Marketing,
        'enabled' => true,
    ]);

    foreach ([NotificationCategoryEnum::Marketing, NotificationCategoryEnum::Account] as $category) {
        $campaign = NotificationCampaign::factory()
            ->channels([CampaignChannelEnum::Mail])
            ->category($category)
            ->create(['audience' => CampaignAudienceEnum::Customers, 'filters' => []]);

        SendNotificationCampaignJob::dispatchSync($campaign);
    }

    [$marketing, $account] = array_map(
        fn ($sent) => $sent->getOriginalMessage()->getHeaders(),
        app('mail.manager')->mailer('array')->getSymfonyTransport()->messages()->all(),
    );

    expect($marketing->has('List-Unsubscribe'))->toBeTrue()
        ->and($marketing->get('List-Unsubscribe')->getBodyAsString())->toContain('/notifications/unsubscribe/customer/'.$customer->uuid)
        ->and($marketing->get('List-Unsubscribe-Post')->getBodyAsString())->toBe('List-Unsubscribe=One-Click')
        ->and($account->has('List-Unsubscribe'))->toBeFalse()
        ->and($account->has('List-Unsubscribe-Post'))->toBeFalse();
});
