<?php

declare(strict_types=1);

use App\Enums\CampaignChannelEnum;
use App\Enums\OtpChannelEnum;
use App\Enums\OtpPurposeEnum;
use App\Jobs\SendOneTimeCodeEmail;
use App\Models\NotificationCampaign;
use App\Models\User;
use App\Notifications\CampaignMail;
use App\Support\Mail\Brand;
use App\Support\Otp\OtpService;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

function sentMessages(): array
{
    return app('mail.manager')->mailer('array')->getSymfonyTransport()->messages()->all();
}

beforeEach(function (): void {
    config(['mail.default' => 'array', 'queue.default' => 'sync']);
});

it('renders a queued notification in the recipient language', function (): void {
    $user = User::factory()->create(['locale' => 'ar']);
    $campaign = NotificationCampaign::factory()
        ->channels([CampaignChannelEnum::Mail])
        ->create(['content' => ['mail' => ['subject' => 'Offer']]]);

    expect(new CampaignMail($campaign))->toBeInstanceOf(Illuminate\Contracts\Queue\ShouldQueue::class);

    app()->setLocale('en');
    Notification::send($user, new CampaignMail($campaign));

    $html = sentMessages()[0]->getOriginalMessage()->getHtmlBody();

    expect(sentMessages())->toHaveCount(1)
        ->and($html)->toContain('lang="ar"')->toContain('dir="rtl"')
        ->and($html)->not->toMatch('/\bmail\.[a-z_]+(?:\.[a-z_]+)*\b/');
});

it('delivers the one-time code mail in the requested locale with the code only in the body', function (): void {
    Queue::fake();
    app()->setLocale('ar');
    app(OtpService::class)->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Email, 'ann@example.test');

    $job = Queue::pushed(SendOneTimeCodeEmail::class)->sole();
    $payload = serialize($job);
    $job->handle();

    $message = sentMessages()[0]->getOriginalMessage();
    preg_match('/\b(\d{6})\b/', strip_tags($message->getHtmlBody()), $match);

    expect($job->locale)->toBe('ar')
        ->and($message->getSubject())->toBe(__('mail.code.subject', locale: 'ar'))
        ->and($message->getSubject())->not->toContain($match[1])
        ->and($payload)->not->toContain($match[1])
        ->and($message->getHtmlBody())->toContain('dir="rtl"')->not->toMatch('/\bmail\.[a-z_]+(?:\.[a-z_]+)*\b/')
        ->and($message->getTextBody())->toContain($match[1]);
});

it('makes a relative logo path absolute', function (): void {
    config(['app.url' => 'https://app.example.test/', 'mail.brand.logo_url' => 'images/x.png']);

    expect(Brand::logoUrl())->toBe('https://app.example.test/images/x.png');
});

it('rejects non-hex brand colours', function (string $value): void {
    config(['mail.brand.color' => $value]);

    expect(Brand::color())->toBe('#18181b');
})->with(['name' => 'red', 'injection' => '#fff;}body{x', 'short' => '#12', 'empty' => '']);
