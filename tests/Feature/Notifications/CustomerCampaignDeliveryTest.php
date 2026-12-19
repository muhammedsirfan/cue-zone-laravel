<?php

declare(strict_types=1);

use App\Enums\CampaignAudienceEnum;
use App\Enums\CampaignChannelEnum;
use App\Enums\NotificationCategoryEnum;
use App\Jobs\SendNotificationCampaignJob;
use App\Models\CampaignChannelDelivery;
use App\Models\Customer;
use App\Models\CustomerNotificationPreference;
use App\Models\NotificationCampaign;
use App\Notifications\CampaignMail;
use App\Support\Notifications\Channels\DatabaseCampaignChannel;

function inboxCampaign(): NotificationCampaign
{
    return NotificationCampaign::factory()
        ->channels([CampaignChannelEnum::Database])
        ->create(['audience' => CampaignAudienceEnum::Customers, 'filters' => []]);
}

function consentingTo(CampaignChannelEnum $channel): Customer
{
    $customer = Customer::factory()->create();
    CustomerNotificationPreference::factory()->create([
        'customer_id' => $customer->id,
        'channel' => $channel,
        'category' => NotificationCategoryEnum::Marketing,
        'enabled' => true,
    ]);

    return $customer;
}

it('writes the customer inbox entry for a consenting customer only', function (): void {
    $yes = consentingTo(CampaignChannelEnum::Database);
    $no = Customer::factory()->create();
    $campaign = inboxCampaign();

    SendNotificationCampaignJob::dispatchSync($campaign);

    expect($yes->notifications()->sole()->data['campaign_uuid'])->toBe($campaign->uuid)
        ->and($no->notifications()->count())->toBe(0);
});

it('writes no duplicate entries when a failed in-app send is retried', function (): void {
    config(['push.chunk_size' => 2]);
    $customers = collect(range(1, 5))->map(fn (): Customer => consentingTo(CampaignChannelEnum::Database));
    $campaign = inboxCampaign();

    $job = new SendNotificationCampaignJob($campaign);
    app()->call($job->handle(...));

    // A second full run is a retry: the channel resumes after its cursor and writes nothing again.
    $delivery = CampaignChannelDelivery::query()->where('campaign_id', $campaign->id)->sole();
    $delivery->forceFill(['state' => App\Enums\CampaignStateEnum::Failed])->save();
    app()->call([new SendNotificationCampaignJob($campaign->fresh()), 'handle']);

    foreach ($customers as $customer) {
        expect($customer->notifications()->count())->toBe(1);
    }

    expect($delivery->fresh()->resume_after_id)->toBe($customers->max('id'));
});

it('resumes a partly written in-app send after the last committed chunk', function (): void {
    config(['push.chunk_size' => 2]);
    $customers = collect(range(1, 4))->map(fn (): Customer => consentingTo(CampaignChannelEnum::Database))->sortBy('id')->values();
    $campaign = inboxCampaign();

    // Chunk one was committed before the first attempt died.
    CampaignChannelDelivery::query()->create([
        'campaign_id' => $campaign->id,
        'channel' => CampaignChannelEnum::Database->value,
        'state' => App\Enums\CampaignStateEnum::Failed,
        'sent_count' => 2,
        'resume_after_id' => $customers[1]->id,
    ]);

    $result = app(DatabaseCampaignChannel::class)->send($campaign, fn (): bool => true);

    expect($customers[0]->notifications()->count())->toBe(0)
        ->and($customers[2]->notifications()->count())->toBe(1)
        ->and($customers[3]->notifications()->count())->toBe(1)
        ->and($result->sent)->toBe(4);
});

it('checks consent again when the queued mail runs', function (): void {
    $stays = consentingTo(CampaignChannelEnum::Mail);
    $leaves = consentingTo(CampaignChannelEnum::Mail);
    $campaign = NotificationCampaign::factory()
        ->channels([CampaignChannelEnum::Mail])
        ->create(['audience' => CampaignAudienceEnum::Customers, 'filters' => []]);

    // Composed with both consenting; one withdraws before the queued job runs.
    $notification = new CampaignMail($campaign);
    CampaignChannelDelivery::query()->create(['campaign_id' => $campaign->id, 'channel' => 'mail', 'state' => App\Enums\CampaignStateEnum::Sending, 'pending_count' => 2]);
    $leaves->notificationPreferences()->update(['enabled' => false]);

    foreach ([$stays, $leaves] as $customer) {
        Illuminate\Support\Facades\Notification::sendNow($customer, $notification);
    }

    $messages = app('mail.manager')->mailer('array')->getSymfonyTransport()->messages()->all();
    $delivery = CampaignChannelDelivery::query()->where('campaign_id', $campaign->id)->sole();

    expect($messages)->toHaveCount(1)
        ->and($messages[0]->getEnvelope()->getRecipients()[0]->getAddress())->toBe($stays->email)
        ->and($delivery->pending_count)->toBe(0)
        ->and($delivery->sent_count)->toBe(1);
});

it('does not send mail to a customer blocked after the campaign was composed', function (): void {
    $customer = consentingTo(CampaignChannelEnum::Mail);
    $campaign = NotificationCampaign::factory()
        ->channels([CampaignChannelEnum::Mail])
        ->create(['audience' => CampaignAudienceEnum::Customers, 'filters' => []]);
    $customer->forceFill(['status' => 0])->save();

    Illuminate\Support\Facades\Notification::sendNow($customer, new CampaignMail($campaign));

    expect(app('mail.manager')->mailer('array')->getSymfonyTransport()->messages()->all())->toBeEmpty();
});
