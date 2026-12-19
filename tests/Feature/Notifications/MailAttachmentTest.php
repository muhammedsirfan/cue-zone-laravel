<?php

declare(strict_types=1);

use App\Enums\CampaignChannelEnum;
use App\Jobs\SendNotificationCampaignJob;
use App\Models\NotificationCampaign;
use App\Models\User;
use App\Notifications\CampaignMail;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

use function Pest\Laravel\post;

/** A campaign carrying one stored attachment reference. */
function campaignWithAttachment(string $reference): NotificationCampaign
{
    return NotificationCampaign::factory()
        ->channels([CampaignChannelEnum::Mail])
        ->create(['content' => ['mail' => [
            'subject' => 'With a file',
            'attachments' => [$reference],
        ]]]);
}

it('attaches a stored file to the email', function (): void {
    Storage::fake('local');
    $token = Str::uuid()->toString();
    Storage::disk('local')->put("uploads/attachment/{$token}/price-list.pdf", '%PDF-1.4');

    $mail = new CampaignMail(campaignWithAttachment("local:uploads/attachment/{$token}/price-list.pdf"))
        ->toMail(User::factory()->create());

    expect($mail->rawAttachments)->toHaveCount(1);
});

it('refuses to read a file the sender crafted a reference for', function (string $reference): void {
    Storage::fake('local');

    // Nothing outside our own `uploads/` tree may become a mail attachment,
    // however the value reached the campaign.
    $mail = new CampaignMail(campaignWithAttachment($reference))
        ->toMail(User::factory()->create());

    expect($mail->rawAttachments)->toBeEmpty();
})->with([
    'traversal' => 'local:uploads/../../../.env',
    'absolute path' => 'local:/etc/passwd',
    'external url' => 'https://evil.example/x.pdf',
    'unknown disk' => 'nope:uploads/attachment/aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa/x.pdf',
]);

it('skips an attachment that has since been deleted', function (): void {
    Storage::fake('local');

    // A missing file must not fail the whole send for everyone.
    $mail = new CampaignMail(campaignWithAttachment(
        'local:uploads/attachment/'.Str::uuid()->toString().'/gone.pdf',
    ))
        ->toMail(User::factory()->create());

    expect($mail->rawAttachments)->toBeEmpty();
});

it('sends cleanly when a campaign has no attachments', function (): void {
    Storage::fake('public');
    Storage::fake('local');
    fakeMessaging();
    User::factory()->create();

    $campaign = NotificationCampaign::factory()
        ->channels([CampaignChannelEnum::Mail])
        ->create();

    SendNotificationCampaignJob::dispatchSync($campaign);

    expect($campaign->fresh()->deliveries()->sole()->failed_count)->toBe(0);
});

it('promotes an uploaded attachment out of the temporary area, onto the private disk', function (): void {
    Storage::fake('public');
    Storage::fake('local');
    actingAsAdmin();

    // The uploader hands back a token, which the controller then promotes.
    $token = post(route('upload'), [
        'file' => UploadedFile::fake()->create('terms.pdf', 12, 'application/pdf'),
        'type' => 'attachment',
    ])->assertCreated()->json('file_token');

    post(route('admin.notifications.store'), [
        'channels' => [CampaignChannelEnum::Mail->value],
        'category' => 'marketing',
        'title' => 'With attachment',
        'body' => 'Body.',
        'audience' => 'filters',
        'schedule' => false,
        'content' => ['mail' => ['attachments' => [$token]]],
    ])->assertSessionHasNoErrors()->assertRedirect();

    $stored = NotificationCampaign::query()->sole()->contentFor(CampaignChannelEnum::Mail)['attachments'][0];

    // Left staged, the file is pruned after 24 hours and the email arrives with
    // a broken attachment the next day. Attachments are promoted PRIVATE: they
    // travel as bytes inside the mail, so they never need a public URL.
    expect($stored)->toBe("local:uploads/attachment/{$token}/terms.pdf");

    Storage::disk('local')->assertExists("uploads/attachment/{$token}/terms.pdf");
    Storage::disk('public')->assertMissing("uploads/attachment/{$token}/terms.pdf");
});
