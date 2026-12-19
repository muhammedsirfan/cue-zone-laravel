<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Support\SecretStash;
use Illuminate\Auth\Notifications\ResetPassword as BaseResetPassword;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use SensitiveParameter;

/**
 * The framework's reset email with its wording in `lang/*\/mail.php`, so it
 * follows the recipient's language like every other branded mail.
 *
 * Queued, and the queue payload (jobs and failed_jobs rows, kept for days) holds
 * a {@see SecretStash} key in `$token`, never the reset token. A token that has
 * left the stash fails the job rather than mailing a link that cannot work, and
 * the link is built from `APP_URL`, so it never depends on a request host.
 */
abstract class ResetPassword extends BaseResetPassword implements ShouldQueue
{
    use Queueable;

    private const string SCOPE = 'auth:reset';

    public int $tries = 1;

    public function __construct(#[SensitiveParameter] string $token)
    {
        parent::__construct(SecretStash::put(self::SCOPE, $token, (int) config('auth.passwords.'.$this->broker().'.expire') + 5));
    }

    final public function plainToken(): string
    {
        return SecretStash::get(self::SCOPE, $this->token);
    }

    /**
     * @param  string  $url
     */
    protected function buildMailMessage($url): MailMessage
    {
        return (new MailMessage)
            ->subject(__('mail.password_reset.subject'))
            ->line(__('mail.password_reset.intro'))
            ->action(__('mail.password_reset.action'), $url)
            ->line(__('mail.password_reset.expires', ['count' => config('auth.passwords.'.$this->broker().'.expire')]))
            ->line(__('mail.password_reset.not_you'));
    }

    /**
     * The password broker whose link lifetime the mail states.
     */
    protected function broker(): string
    {
        return 'users';
    }

    /**
     * The named route of the reset page the link opens.
     */
    protected function routeName(): string
    {
        return 'password.reset';
    }

    /**
     * @param  mixed  $notifiable
     */
    protected function resetUrl($notifiable): string
    {
        return mb_rtrim((string) config('app.url'), '/').route($this->routeName(), [
            'token' => $this->plainToken(),
            'email' => $notifiable->getEmailForPasswordReset(),
        ], false);
    }
}
