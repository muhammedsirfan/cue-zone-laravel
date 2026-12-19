<?php

declare(strict_types=1);

namespace App\Support\Mail;

use App\Models\Customer;
use App\Models\User;
use App\Notifications\CustomerResetPassword;
use App\Notifications\ResetPassword;
use App\Notifications\StaffResetPassword;
use Illuminate\Mail\Markdown;
use Illuminate\Support\Facades\URL;
use InvalidArgumentException;

/**
 * Every foundation mail, built from sample data and rendered in a chosen
 * locale, for the staff preview page. A project's own mails join by adding an
 * entry here.
 */
final class MailPreviews
{
    private const string SAMPLE_CODE = '123456';

    /**
     * @return array<string, string> Preview key => label.
     */
    public static function labels(): array
    {
        return [
            'password-reset' => 'Password reset (staff)',
            'customer-password-reset' => 'Password reset (customer)',
            'one-time-code' => 'One-time code',
            'campaign' => 'Campaign',
        ];
    }

    /**
     * @return array{subject: string, html: string, text: string}
     */
    public static function render(string $key, string $locale): array
    {
        $original = app()->getLocale();
        app()->setLocale($locale);

        try {
            [$subject, $view, $data] = self::definition($key);
            $markdown = app(Markdown::class);

            return [
                'subject' => $subject,
                'html' => (string) $markdown->render($view, $data),
                'text' => (string) $markdown->renderText($view, $data),
            ];
        } finally {
            app()->setLocale($original);
        }
    }

    /**
     * @return array{0: string, 1: string, 2: array<string, mixed>}
     */
    private static function definition(string $key): array
    {
        return match ($key) {
            'password-reset' => self::fromNotification(new StaffResetPassword('sample-token'), new User(['email' => 'sample@example.test'])),
            'customer-password-reset' => self::fromNotification(new CustomerResetPassword('sample-token'), new Customer(['email' => 'sample@example.test'])),
            'one-time-code' => [__('mail.code.subject'), 'mail.one-time-code', ['code' => self::SAMPLE_CODE, 'minutes' => 10]],
            'campaign' => [
                __('mail.preview.campaign_title'),
                'mail.campaign',
                [
                    'sentAt' => now()->format('j M Y, g:i A T'),
                    'html' => '<p>'.e(__('mail.preview.campaign_body')).'</p>',
                    'text' => __('mail.preview.campaign_body'),
                    'title' => __('mail.preview.campaign_title'),
                    'unsubscribeUrl' => URL::to('/'),
                ],
            ],
            default => throw new InvalidArgumentException("Unknown mail preview [{$key}]."),
        };
    }

    /**
     * @return array{0: string, 1: string, 2: array<string, mixed>}
     */
    private static function fromNotification(ResetPassword $notification, User|Customer $notifiable): array
    {
        $message = $notification->toMail($notifiable);

        return [(string) $message->subject, (string) $message->markdown, $message->data()];
    }
}
