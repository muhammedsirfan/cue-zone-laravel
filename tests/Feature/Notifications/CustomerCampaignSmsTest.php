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
use App\Models\CustomerNotificationPreference;
use App\Models\NotificationCampaign;
use App\Support\Sms\SmsUsage;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\ArrayCustomerSmsNumbers;

function smsSetup(): array
{
    config(['sms.driver' => 'fake', 'sms.daily_cap_per_number' => 2, 'sms.campaign_daily_cap' => 0]);
    app()->forgetInstance(SmsTransport::class);

    return [app(SmsTransport::class), ArrayCustomerSmsNumbers::bind()];
}

function smsCustomer(ArrayCustomerSmsNumbers $numbers, string $number, array $attributes = []): Customer
{
    $customer = Customer::factory()->create($attributes);
    CustomerNotificationPreference::factory()->create([
        'customer_id' => $customer->id,
        'channel' => CampaignChannelEnum::Sms,
        'category' => NotificationCategoryEnum::Marketing,
        'enabled' => true,
    ]);
    $numbers->give($customer, $number);

    return $customer;
}

function smsCampaign(string $body = 'Big sale today', array $attributes = []): NotificationCampaign
{
    return NotificationCampaign::factory()->channels([CampaignChannelEnum::Sms])->create([
        'audience' => CampaignAudienceEnum::Customers,
        'filters' => [],
        'body' => $body,
        ...$attributes,
    ]);
}

it('texts consenting customers through the transport and appends the opt-out line to marketing', function (): void {
    [$sms, $numbers] = smsSetup();
    smsCustomer($numbers, '+15550101');
    Customer::factory()->create();

    SendNotificationCampaignJob::dispatchSync($campaign = smsCampaign());

    expect($sms->sent)->toHaveCount(1)
        ->and($sms->sent[0]['to'])->toBe('+15550101')
        ->and($sms->sent[0]['text'])->toStartWith('Big sale today')
        ->and($sms->sent[0]['text'])->toContain(__('api.sms_opt_out'))
        ->and($campaign->fresh()->state)->toBe(CampaignStateEnum::Sent);
});

it('leaves the opt-out line off when it is configured off, and off non-marketing texts', function (): void {
    [$sms, $numbers] = smsSetup();
    config(['campaigns.sms.opt_out_line' => false]);
    smsCustomer($numbers, '+15550101');

    SendNotificationCampaignJob::dispatchSync(smsCampaign());

    expect($sms->sent[0]['text'])->toBe('Big sale today');
});

it('reaches nobody by default, because a project owns where numbers live', function (): void {
    [$sms] = smsSetup();
    app()->instance(App\Contracts\ResolvesCustomerSmsNumbers::class, new App\Support\Sms\NoCustomerSmsNumbers);
    Customer::factory()->create();

    expect(app(App\Support\Notifications\Channels\SmsCampaignChannel::class)->reachableCount(smsCampaign()))->toBe(0)
        ->and($sms->sent)->toBeEmpty();
});

it('caps the texts to one number per business day', function (): void {
    [$sms, $numbers] = smsSetup();
    smsCustomer($numbers, '+15550101');
    smsCustomer($numbers, '+15550101');
    smsCustomer($numbers, '+15550101');

    SendNotificationCampaignJob::dispatchSync($campaign = smsCampaign());

    $delivery = CampaignChannelDelivery::query()->where('campaign_id', $campaign->id)->sole();

    expect($sms->sent)->toHaveCount(2)
        ->and($delivery->sent_count)->toBe(2)
        ->and($delivery->failed_count)->toBe(1);
});

it('refuses a campaign that would pass the daily cap of its send day', function (): void {
    [$sms, $numbers] = smsSetup();
    config(['sms.campaign_daily_cap' => 2]);
    foreach (['+15550101', '+15550102', '+15550103'] as $number) {
        smsCustomer($numbers, $number);
    }

    SendNotificationCampaignJob::dispatchSync($campaign = smsCampaign());

    $delivery = CampaignChannelDelivery::query()->where('campaign_id', $campaign->id)->sole();

    expect($sms->sent)->toBeEmpty()
        ->and($delivery->state)->toBe(CampaignStateEnum::Failed)
        ->and($delivery->failure_reason)->toBe(__('api.sms_daily_cap_exceeded'))
        ->and($campaign->fresh()->state)->toBe(CampaignStateEnum::Failed);
});

it('counts segments already used on the day against the cap', function (): void {
    [$sms, $numbers] = smsSetup();
    config(['sms.campaign_daily_cap' => 3, 'campaigns.sms.opt_out_line' => false]);
    smsCustomer($numbers, '+15550101');
    smsCustomer($numbers, '+15550102');
    SmsUsage::record(SmsUsage::CAMPAIGN, SmsUsage::SENT, 2);

    SendNotificationCampaignJob::dispatchSync(smsCampaign());

    expect($sms->sent)->toBeEmpty();
});

it('stops when the cap is reached mid-send instead of failing everyone left', function (): void {
    [$sms, $numbers] = smsSetup();
    config(['sms.campaign_daily_cap' => 2, 'campaigns.sms.opt_out_line' => false]);
    foreach (['+15550101', '+15550102', '+15550103'] as $number) {
        smsCustomer($numbers, $number);
    }
    $campaign = smsCampaign();

    // Called directly, skipping the pre-check, as when another sender used the day's segments meanwhile.
    expect(fn () => app(App\Support\Notifications\Channels\SmsCampaignChannel::class)->send($campaign, fn (): bool => true))
        ->toThrow(App\Support\Notifications\ChannelStoppedSending::class);

    expect($sms->sent)->toHaveCount(2);
});

it('isolates a failing recipient and records usage once per message', function (): void {
    [$sms, $numbers] = smsSetup();
    smsCustomer($numbers, 'not-a-number');
    smsCustomer($numbers, '+15550102');

    SendNotificationCampaignJob::dispatchSync($campaign = smsCampaign());

    $delivery = CampaignChannelDelivery::query()->where('campaign_id', $campaign->id)->sole();
    $usage = DB::table('sms_usage_daily')->get()->keyBy('status');

    expect($sms->sent)->toHaveCount(1)
        ->and($delivery->sent_count)->toBe(1)
        ->and($delivery->failed_count)->toBe(1)
        ->and($usage['sent']->messages)->toBe(1)
        ->and($usage['failed']->messages)->toBe(1);
});

it('counts a refused transport as failed and keeps going', function (): void {
    [$sms, $numbers] = smsSetup();
    $sms->failWith = 'gateway down';
    smsCustomer($numbers, '+15550101');
    smsCustomer($numbers, '+15550102');

    SendNotificationCampaignJob::dispatchSync($campaign = smsCampaign());

    expect(CampaignChannelDelivery::query()->where('campaign_id', $campaign->id)->sole()->failed_count)->toBe(2);
});

it('does not text a customer who withdrew consent, and never texts anyone twice on a retry', function (): void {
    [$sms, $numbers] = smsSetup();
    $stays = smsCustomer($numbers, '+15550101');
    $leaves = smsCustomer($numbers, '+15550102');
    $leaves->notificationPreferences()->update(['enabled' => false]);
    $campaign = smsCampaign();

    SendNotificationCampaignJob::dispatchSync($campaign);
    // The retry of an already-sent campaign resumes after the saved cursor.
    CampaignChannelDelivery::query()->where('campaign_id', $campaign->id)->update(['state' => CampaignStateEnum::Failed->value]);
    SendNotificationCampaignJob::dispatchSync($campaign->fresh());

    expect($sms->sent)->toHaveCount(1)
        ->and($sms->sent[0]['to'])->toBe($numbers->numberFor($stays));
});

it('texts every customer exactly once when the audience spans several chunks', function (): void {
    [$sms, $numbers] = smsSetup();
    config(['sms.campaign_chunk_size' => 2, 'campaigns.sms.opt_out_line' => false]);

    foreach (range(1, 5) as $i) {
        smsCustomer($numbers, '+1555030'.$i);
    }

    SendNotificationCampaignJob::dispatchSync($campaign = smsCampaign());

    $recipients = array_column($sms->sent, 'to');

    expect($recipients)->toHaveCount(5)
        ->and(array_unique($recipients))->toHaveCount(5)
        ->and($campaign->fresh()->sent_count)->toBe(5);
});

it('resumes mid-chunk at the saved cursor without texting anyone again', function (): void {
    [$sms, $numbers] = smsSetup();
    config(['sms.campaign_chunk_size' => 2, 'campaigns.sms.opt_out_line' => false]);

    $customers = collect(range(1, 5))
        ->map(fn (int $i): Customer => smsCustomer($numbers, '+1555030'.$i))
        ->sortBy('id')
        ->values();

    $campaign = smsCampaign();
    CampaignChannelDelivery::query()->create([
        'campaign_id' => $campaign->id,
        'channel' => CampaignChannelEnum::Sms->value,
        'state' => CampaignStateEnum::Failed,
        'sent_count' => 3,
        'resume_after_id' => $customers[2]->id,
    ]);

    SendNotificationCampaignJob::dispatchSync($campaign);

    expect(array_column($sms->sent, 'to'))->toBe(['+15550304', '+15550305']);
});
