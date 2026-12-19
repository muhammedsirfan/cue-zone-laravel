<?php

declare(strict_types=1);

use App\Contracts\SmsTransport;
use App\Enums\CampaignAudienceEnum;
use App\Enums\CampaignChannelEnum;
use App\Enums\CampaignStateEnum;
use App\Enums\NotificationCategoryEnum;
use App\Jobs\SendNotificationCampaignJob;
use App\Models\CampaignChannelDelivery;
use App\Models\Customer;
use App\Models\CustomerDevice;
use App\Models\CustomerNotificationPreference;
use App\Models\NotificationCampaign;
use App\Models\User;
use App\Models\UserDevice;
use App\Support\Notifications\Channels\SmsCampaignChannel;
use App\Support\Notifications\ChannelStoppedSending;
use Illuminate\Support\Facades\URL;
use Tests\Fixtures\ArrayCustomerSmsNumbers;

use function Pest\Laravel\call;
use function Pest\Laravel\get;

function consentingOn(CampaignChannelEnum $channel): Customer
{
    $customer = Customer::factory()->create();
    CustomerNotificationPreference::factory()->create([
        'customer_id' => $customer->id,
        'channel' => $channel,
        'category' => NotificationCategoryEnum::Marketing,
        'enabled' => true,
    ]);
    CustomerDevice::factory()->create(['customer_id' => $customer->id, 'token' => 'token-'.$customer->id]);

    return $customer;
}

function mailedAddresses(): array
{
    return array_map(
        fn ($sent): string => $sent->getEnvelope()->getRecipients()[0]->getAddress(),
        app('mail.manager')->mailer('array')->getSymfonyTransport()->messages()->all(),
    );
}

it('reaches nobody who withdrew marketing consent after the campaign was queued, on every channel', function (CampaignChannelEnum $channel): void {
    config(['sms.driver' => 'fake', 'sms.daily_cap_per_number' => 3, 'sms.campaign_daily_cap' => 0]);
    app()->forgetInstance(SmsTransport::class);
    $sms = app(SmsTransport::class);
    $numbers = ArrayCustomerSmsNumbers::bind();

    $stays = consentingOn($channel);
    $leaves = consentingOn($channel);
    $numbers->give($stays, '+15550101');
    $numbers->give($leaves, '+15550102');

    $campaign = NotificationCampaign::factory()
        ->channels([$channel])
        ->create(['audience' => CampaignAudienceEnum::Customers, 'filters' => []]);

    $seen = [];
    fakeMessaging(function (string $token) use (&$seen): Kreait\Firebase\Messaging\SendReport {
        $seen[] = $token;

        return tokenDelivered($token);
    });

    // The campaign is queued with both consenting; one withdraws before the job runs.
    $leaves->notificationPreferences()->update(['enabled' => false]);

    SendNotificationCampaignJob::dispatchSync($campaign);

    match ($channel) {
        CampaignChannelEnum::Fcm => expect($seen)->toBe(['token-'.$stays->id]),
        CampaignChannelEnum::Mail => expect(mailedAddresses())->toBe([$stays->email]),
        CampaignChannelEnum::Sms => expect(array_column($sms->sent, 'to'))->toBe(['+15550101']),
        CampaignChannelEnum::Database => expect($stays->notifications()->count())->toBe(1)
            ->and($leaves->notifications()->count())->toBe(0),
    };
})->with([
    'push' => CampaignChannelEnum::Fcm,
    'mail' => CampaignChannelEnum::Mail,
    'sms' => CampaignChannelEnum::Sms,
    'in-app' => CampaignChannelEnum::Database,
]);

it('changes nothing on HEAD or on a cookie-less GET of an unsubscribe link', function (): void {
    $customer = Customer::factory()->create();
    $user = User::factory()->create();

    $customerUrl = URL::signedRoute('customer.notifications.unsubscribe', ['customer' => $customer->uuid, 'channel' => 'mail', 'category' => 'marketing']);
    $staffUrl = URL::signedRoute('notifications.unsubscribe', ['user' => $user->uuid, 'channel' => 'mail', 'category' => 'marketing']);

    foreach ([$customerUrl, $staffUrl] as $url) {
        // A scanner sends no cookies and no CSRF token, and may probe with HEAD.
        call('HEAD', $url);
        get($url, ['User-Agent' => 'MailScanner/1.0'])->assertOk();
        call('GET', $url, cookies: [], server: ['HTTP_ACCEPT' => '*/*'])->assertOk();
    }

    expect($customer->notificationPreferences()->count())->toBe(0)
        ->and($user->notificationPreferences()->count())->toBe(0);
});

it('refuses a POST whose subject, channel or category was swapped under the same signature', function (): void {
    $customer = Customer::factory()->create();
    $other = Customer::factory()->create();
    $user = User::factory()->create();
    $otherUser = User::factory()->create();

    $customerUrl = URL::signedRoute('customer.notifications.unsubscribe', ['customer' => $customer->uuid, 'channel' => 'mail', 'category' => 'marketing']);
    $staffUrl = URL::signedRoute('notifications.unsubscribe', ['user' => $user->uuid, 'channel' => 'mail', 'category' => 'marketing']);

    $tampered = [
        str_replace($customer->uuid, $other->uuid, $customerUrl),
        str_replace('/mail/', '/sms/', $customerUrl),
        str_replace('/marketing', '/account', $customerUrl),
        str_replace($user->uuid, $otherUser->uuid, $staffUrl),
        str_replace('/mail/', '/fcm/', $staffUrl),
        str_replace('/marketing', '/account', $staffUrl),
        // A signature lifted onto the other verb's route.
        preg_replace('#/customer/#', '/', $customerUrl),
    ];

    foreach ($tampered as $index => $url) {
        expect($url)->not->toBeNull();

        // Each probe from its own address, so the per-IP bad-signature throttle never answers instead.
        $server = ['REMOTE_ADDR' => '203.0.113.'.($index + 1)];
        call('POST', $url, server: $server)->assertForbidden();
        call('GET', $url, server: $server)->assertForbidden();
    }

    expect($customer->notificationPreferences()->count())->toBe(0)
        ->and($other->notificationPreferences()->count())->toBe(0)
        ->and($user->notificationPreferences()->count())->toBe(0)
        ->and($otherUser->notificationPreferences()->count())->toBe(0);
});

it('texts no one twice and skips no one when an SMS send is retried after stopping mid-run', function (): void {
    config(['sms.driver' => 'fake', 'sms.daily_cap_per_number' => 3, 'sms.campaign_daily_cap' => 0, 'campaigns.sms.opt_out_line' => false]);
    app()->forgetInstance(SmsTransport::class);
    $sms = app(SmsTransport::class);
    $numbers = ArrayCustomerSmsNumbers::bind();

    $customers = collect(['+15550101', '+15550102', '+15550103', '+15550104'])->map(function (string $number) use ($numbers): Customer {
        $customer = consentingOn(CampaignChannelEnum::Sms);
        $numbers->give($customer, $number);

        return $customer;
    });

    $campaign = NotificationCampaign::factory()
        ->channels([CampaignChannelEnum::Sms])
        ->create(['audience' => CampaignAudienceEnum::Customers, 'filters' => [], 'body' => 'Sale']);

    // The day's allowance runs out after two texts: the run stops with two left, cursor on the last one texted.
    config(['sms.campaign_daily_cap' => 2]);
    CampaignChannelDelivery::query()->create(['campaign_id' => $campaign->id, 'channel' => CampaignChannelEnum::Sms->value, 'state' => CampaignStateEnum::Sending]);

    expect(fn () => app(SmsCampaignChannel::class)->send($campaign, fn (): bool => true))->toThrow(ChannelStoppedSending::class);
    expect($sms->sent)->toHaveCount(2);

    // Retry with room again: the other two are texted, the first two are not.
    config(['sms.campaign_daily_cap' => 100]);
    CampaignChannelDelivery::query()->where('campaign_id', $campaign->id)->update(['state' => CampaignStateEnum::Failed->value]);
    SendNotificationCampaignJob::dispatchSync($campaign->fresh());

    $recipients = array_column($sms->sent, 'to');

    expect($recipients)->toHaveCount(4)
        ->and(array_unique($recipients))->toHaveCount(4)
        ->and($recipients)->toEqualCanonicalizing($customers->map(fn (Customer $c): string => $numbers->numberFor($c))->all());
});

it('resumes an SMS send after a crash at the saved cursor without repeating the customer it died on', function (): void {
    config(['sms.driver' => 'fake', 'sms.daily_cap_per_number' => 3, 'sms.campaign_daily_cap' => 0, 'campaigns.sms.opt_out_line' => false]);
    app()->forgetInstance(SmsTransport::class);
    $sms = app(SmsTransport::class);
    $numbers = ArrayCustomerSmsNumbers::bind();

    $customers = collect(range(1, 4))->map(function (int $i) use ($numbers): Customer {
        $customer = consentingOn(CampaignChannelEnum::Sms);
        $numbers->give($customer, '+1555020'.$i);

        return $customer;
    })->sortBy('id')->values();

    $campaign = NotificationCampaign::factory()
        ->channels([CampaignChannelEnum::Sms])
        ->create(['audience' => CampaignAudienceEnum::Customers, 'filters' => [], 'body' => 'Sale']);

    // The first run died while texting the second customer: the cursor was saved before the call.
    CampaignChannelDelivery::query()->create([
        'campaign_id' => $campaign->id,
        'channel' => CampaignChannelEnum::Sms->value,
        'state' => CampaignStateEnum::Failed,
        'sent_count' => 1,
        'resume_after_id' => $customers[1]->id,
    ]);

    SendNotificationCampaignJob::dispatchSync($campaign);

    expect(array_column($sms->sent, 'to'))->toBe(['+15550203', '+15550204']);
});

it('keeps a staff campaign from customers and a customer campaign from staff, on mail and in-app', function (): void {
    $customer = consentingOn(CampaignChannelEnum::Mail);
    CustomerNotificationPreference::factory()->create([
        'customer_id' => $customer->id,
        'channel' => CampaignChannelEnum::Database,
        'category' => NotificationCategoryEnum::Marketing,
        'enabled' => true,
    ]);
    $user = User::factory()->create();
    UserDevice::factory()->create(['user_id' => $user->id]);

    $staffCampaign = NotificationCampaign::factory()
        ->channels([CampaignChannelEnum::Mail, CampaignChannelEnum::Database])
        ->create(['audience' => CampaignAudienceEnum::Filters, 'filters' => []]);

    SendNotificationCampaignJob::dispatchSync($staffCampaign);

    $afterStaffCampaign = mailedAddresses();

    expect($afterStaffCampaign)->not->toContain($customer->email)
        ->and($customer->notifications()->count())->toBe(0);

    $customerCampaign = NotificationCampaign::factory()
        ->channels([CampaignChannelEnum::Mail, CampaignChannelEnum::Database])
        ->create(['audience' => CampaignAudienceEnum::Customers, 'filters' => []]);

    SendNotificationCampaignJob::dispatchSync($customerCampaign);

    $sentByCustomerCampaign = array_slice(mailedAddresses(), count($afterStaffCampaign));

    expect($sentByCustomerCampaign)->toBe([$customer->email])
        ->and($user->notifications()->where('data->campaign_uuid', $customerCampaign->uuid)->count())->toBe(0)
        ->and($customer->notifications()->count())->toBe(1);
});
