<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\CampaignChannelEnum;
use App\Enums\NotificationCategoryEnum;
use App\Helpers\FileHelper;
use App\Models\Customer;
use App\Models\NotificationCampaign;
use App\Models\User;
use App\Support\DisplayTime;
use App\Support\Notifications\CampaignDeliveryLedger;
use App\Support\Uploads\StoredFile;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;
use Symfony\Component\Mime\Email;
use Throwable;

/**
 * A campaign rendered as email. Builds from the campaign's shared message plus
 * its `content.mail` extras (subject, HTML body).
 */
final class CampaignMail extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly NotificationCampaign $campaign) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Consent is checked again when the queued job runs, not only when the
     * campaign resolved its audience: a customer who opted out or was blocked
     * in between must not get the mail. The recipient settles as skipped, so
     * the pending count the channel added does not hang.
     */
    public function shouldSend(object $notifiable, string $channel): bool
    {
        if ($notifiable instanceof Customer
            && (! $notifiable->isActive()
                || ! $notifiable->acceptsNotificationOn(CampaignChannelEnum::Mail, $this->campaign->category))) {
            CampaignDeliveryLedger::skipped($this->campaign, CampaignChannelEnum::Mail);

            return false;
        }

        return true;
    }

    /**
     * The queue's final word on a recipient whose email never left: settles the
     * pending count {@see \App\Support\Notifications\Channels\MailCampaignChannel} added.
     */
    public function failed(Throwable $exception): void
    {
        CampaignDeliveryLedger::failed($this->campaign, CampaignChannelEnum::Mail);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $channel = CampaignChannelEnum::Mail;
        $content = $this->campaign->contentFor($channel);

        $unsubscribeUrl = $this->unsubscribeUrl($notifiable);

        $message = (new MailMessage)
            ->subject((string) $this->campaign->valueFor($channel, 'subject'))
            ->markdown('mail.campaign', [
                // Rendered here, not in a browser, so the recipient's own zone
                // has to come from the device they last used.
                'sentAt' => $this->sentAtForRecipient($notifiable),
                // Falls back to the shared plain-text body when the operator
                // wrote no rich content for email specifically.
                'html' => $content['html'] ?? null,
                'text' => (string) $this->campaign->valueFor($channel, 'body'),
                'title' => (string) $this->campaign->valueFor($channel, 'title'),
                'unsubscribeUrl' => $unsubscribeUrl,
            ]);

        // RFC 8058 one-click, marketing only: transactional mail has no list to leave.
        if ($unsubscribeUrl !== null && $this->campaign->category === NotificationCategoryEnum::Marketing) {
            $message->withSymfonyMessage(static function (Email $email) use ($unsubscribeUrl): void {
                $email->getHeaders()
                    ->addTextHeader('List-Unsubscribe', "<{$unsubscribeUrl}>")
                    ->addTextHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');
            });
        }

        foreach ($this->attachments($content) as $file) {
            $message->attachData(
                $file->filesystem()->get($file->path),
                basename($file->path),
                ['mime' => $file->filesystem()->mimeType($file->path) ?: 'application/octet-stream'],
            );
        }

        return $message;
    }

    /**
     * The stored attachments, skipping any file that has since been deleted —
     * a missing attachment must not fail the whole send.
     *
     * Resolved through FileHelper::find(), which returns null for anything that
     * is not a reference this application wrote. That is what stops a crafted
     * `attachments` value turning into a read of an arbitrary file on the
     * server. The bytes are attached rather than a path, so an attachment on a
     * remote disk works exactly like one on a local disk.
     *
     * @param  array<string, mixed>  $content
     * @return array<int, StoredFile>
     */
    private function attachments(array $content): array
    {
        $files = [];

        foreach ((array) ($content['attachments'] ?? []) as $reference) {
            $file = is_string($reference) ? FileHelper::find($reference) : null;

            if ($file instanceof StoredFile) {
                $files[] = $file;
            }
        }

        return $files;
    }

    /**
     * The send time on the recipient's clock, labelled with their zone.
     */
    private function sentAtForRecipient(object $notifiable): string
    {
        $zone = $notifiable instanceof User
            ? $notifiable->timezone()
            : DisplayTime::name();

        return now()->setTimezone($zone)->format('j M Y, g:i A T');
    }

    /**
     * Signed and auth-free: an unsubscribe link that demands a login is not an
     * unsubscribe link. The signature is what stops one user unsubscribing
     * another, so the URL carries no secret of its own.
     */
    private function unsubscribeUrl(object $notifiable): ?string
    {
        if (! $this->campaign->category->isOptOutable()) {
            return null;
        }

        if ($notifiable instanceof Customer) {
            return URL::signedRoute('customer.notifications.unsubscribe', [
                'customer' => $notifiable->uuid,
                'channel' => CampaignChannelEnum::Mail->value,
                'category' => $this->campaign->category->value,
            ]);
        }

        if (! $notifiable instanceof User) {
            return null;
        }

        return URL::signedRoute('notifications.unsubscribe', [
            'user' => $notifiable->uuid,
            'channel' => CampaignChannelEnum::Mail->value,
            'category' => $this->campaign->category->value,
        ]);
    }
}
