<?php

declare(strict_types=1);

use App\Mail\OneTimeCodeMail;
use App\Models\Customer;
use App\Models\User;
use App\Notifications\CustomerResetPassword;
use App\Notifications\StaffResetPassword;
use App\Support\Mail\Brand;
use App\Support\Mail\MailPreviews;
use App\Support\Otp\CodeStash;
use Illuminate\Mail\Markdown;
use Illuminate\Support\Facades\Notification;

beforeEach(function (): void {
    config([
        'mail.brand.name' => 'Acme Co',
        'mail.brand.color' => '#123abc',
        'mail.brand.logo_url' => '/images/email/logo@2x.png',
        'app.url' => 'https://app.example.test',
    ]);
});

dataset('mails', array_keys(MailPreviews::labels()));
dataset('locales', ['en', 'ar']);

it('renders every mail on the branded layout in both languages', function (string $key, string $locale): void {
    $mail = MailPreviews::render($key, $locale);

    expect($mail['html'])
        ->toContain('lang="'.$locale.'"')
        ->toContain('dir="'.($locale === 'ar' ? 'rtl' : 'ltr').'"')
        ->toContain('Acme Co')
        ->toContain('#123abc')
        ->toContain('src="https://app.example.test/images/email/logo@2x.png"')
        ->toContain('prefers-color-scheme: dark')
        ->and($mail['text'])->not->toBeEmpty()->not->toContain('<')
        ->and($mail['subject'])->not->toBeEmpty();

    foreach ($mail as $part) {
        expect($part)->not->toMatch('/\b(?:mail|ui|auth)\.[a-z_]+(?:\.[a-z_]+)*\b/');
    }
})->with('mails')->with('locales');

it('words the footer reason and copyright in the recipient language', function (): void {
    $mail = MailPreviews::render('one-time-code', 'ar');

    expect($mail['html'])->toContain(__('mail.reason.code', locale: 'ar'))
        ->and($mail['text'])->toContain(__('mail.copyright', ['year' => date('Y'), 'app' => 'Acme Co'], 'ar'));
});

it('puts the unsubscribe link and the sent time in the campaign footer', function (): void {
    $mail = MailPreviews::render('campaign', 'en');

    expect($mail['html'])->toContain('Unsubscribe from these emails')
        ->and($mail['text'])->toContain('Unsubscribe from these emails: ');
});

it('shows the footer address and support address only when configured', function (): void {
    expect(MailPreviews::render('campaign', 'en')['html'])->not->toContain('Need help?');

    config(['mail.brand.footer_address' => '1 Main Street', 'mail.brand.support_email' => 'help@example.test']);

    expect(MailPreviews::render('campaign', 'en')['html'])->toContain('1 Main Street')->toContain('help@example.test');
});

it('follows the recipient preferred locale when a notification is sent', function (): void {
    config(['mail.default' => 'array']);
    $user = User::factory()->create(['locale' => 'ar']);

    Notification::sendNow($user, new StaffResetPassword('sample-token'));

    $message = app('mail.manager')->mailer('array')->getSymfonyTransport()->messages()->sole()->getOriginalMessage();

    expect($message->getHtmlBody())->toContain('dir="rtl"')->toContain('lang="ar"')->toContain('Acme Co')
        ->and($message->getTextBody())->not->toBeEmpty()
        ->and($message->getSubject())->toBe(__('mail.password_reset.subject', locale: 'ar'));
});

it('keeps the one-time code out of the subject and the preheader', function (): void {
    $code = '482913';
    $mail = new OneTimeCodeMail(CodeStash::put($code), 5);
    $html = $mail->render();

    preg_match('/<div class="preheader"[^>]*>(.*?)<\/div>/s', $html, $preheader);

    expect($html)->toContain($code)
        ->and($preheader[1])->not->toContain($code)
        ->and($mail->envelope()->subject)->not->toContain($code);
});

it('shows the button with a text link fallback', function (): void {
    $html = MailPreviews::render('password-reset', 'en')['html'];

    expect($html)->toContain(__('mail.button_fallback'))
        ->and(mb_substr_count($html, 'reset-password/sample-token'))->toBeGreaterThanOrEqual(2);
});

it('falls back to a safe colour and resolves the logo against the app URL', function (): void {
    config(['mail.brand.color' => 'red; background: url(x)', 'mail.brand.logo_url' => 'https://cdn.example.test/logo.png']);

    expect(Brand::color())->toBe('#18181b')
        ->and(Brand::logoUrl())->toBe('https://cdn.example.test/logo.png');
});

it('keeps a campaign title and body in their own direction inside an rtl layout', function (): void {
    app()->setLocale('ar');

    $html = (string) app(Markdown::class)->render('mail.campaign', [
        'sentAt' => null, 'html' => null, 'text' => 'An English offer', 'title' => 'Big sale', 'unsubscribeUrl' => null,
    ]);

    preg_match('/<div dir="auto"[^>]*>(.*?)<\/div>/s', $html, $block);

    expect($html)->toContain('dir="rtl"')
        ->and($block[1])->toContain('Big sale')->toContain('An English offer')
        ->and($block[1])->not->toContain(__('mail.reason.campaign', ['app' => 'Acme Co'], 'ar'));
});

it('reads the reset link lifetime from the recipient broker', function (): void {
    config(['auth.passwords.users.expire' => 60, 'auth.passwords.customers.expire' => 15]);

    expect(MailPreviews::render('customer-password-reset', 'en')['text'])->toContain('expires in 15 minutes')
        ->and(MailPreviews::render('password-reset', 'en')['text'])->toContain('expires in 60 minutes');
});

it('prints the plain-text campaign body as written', function (): void {
    $text = (string) app(Markdown::class)->renderText('mail.campaign', [
        'sentAt' => null, 'html' => null, 'text' => 'Use code <VIP> today', 'title' => 'Hi', 'unsubscribeUrl' => null,
    ]);

    expect($text)->toContain('Use code <VIP> today');
});

it('builds a customer reset mail in the customer locale and direction', function (): void {
    config(['mail.default' => 'array']);
    $customer = Customer::factory()->create(['locale' => 'ar']);

    Notification::sendNow($customer, new CustomerResetPassword('sample-token'));

    $message = app('mail.manager')->mailer('array')->getSymfonyTransport()->messages()->sole()->getOriginalMessage();

    expect($message->getHtmlBody())->toContain('dir="rtl"')->toContain('lang="ar"')
        ->and($message->getSubject())->toBe(__('mail.password_reset.subject', locale: 'ar'));
});
