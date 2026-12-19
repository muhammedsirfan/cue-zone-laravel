<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\CampaignChannelEnum;
use App\Enums\NotificationCategoryEnum;
use App\Models\User;
use App\Support\Fcm\PushMessage;
use App\Traits\BroadcastsToInbox;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use NotificationChannels\Fcm\FcmChannel;
use NotificationChannels\Fcm\FcmMessage;

/**
 * A ticket was assigned to a staff member or changed status. Always in the bell;
 * by email and push only when it matters, and each person can switch those off
 * under Settings → Notifications (the Account category).
 *
 * Carries a snapshot rather than the Ticket: a queue worker has no vendor
 * context, so the vendor scope would hide the model when it is restored.
 */
final class TicketActivity extends Notification implements ShouldQueue
{
    use BroadcastsToInbox {
        via as inboxChannels;
    }
    use Queueable;

    /**
     * @param  array{uuid: string, number: string, device: string, shop: string, actor: string, title: string, body: string}  $ticket
     */
    public function __construct(public readonly array $ticket, public readonly bool $important)
    {
        $this->afterCommit();
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        $channels = $this->inboxChannels($notifiable);

        if (! $this->important || ! $notifiable instanceof User) {
            return $channels;
        }

        if ($notifiable->email !== null && $this->accepts($notifiable, CampaignChannelEnum::Mail)) {
            $channels[] = 'mail';
        }

        if ($notifiable->routeNotificationForFcm() !== [] && $this->accepts($notifiable, CampaignChannelEnum::Fcm)) {
            $channels[] = FcmChannel::class;
        }

        return $channels;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'category' => NotificationCategoryEnum::Account->value,
            'title' => $this->ticket['title'],
            'body' => $this->ticket['body'],
            'link' => $this->link(),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("{$this->ticket['shop']}: {$this->ticket['title']}")
            ->greeting($this->ticket['title'])
            ->line($this->ticket['body'])
            ->line("Device: {$this->ticket['device']}")
            ->action('Open ticket', $this->link())
            ->salutation($this->ticket['shop']);
    }

    public function toFcm(object $notifiable): FcmMessage
    {
        $message = new PushMessage(
            title: $this->ticket['title'],
            body: $this->ticket['body'],
            actionUrl: $this->link(),
            tag: 'ticket-'.$this->ticket['uuid'],
            category: NotificationCategoryEnum::Account,
        );

        return FcmMessage::create()->data($message->toDataPayload());
    }

    private function link(): string
    {
        return route('vendor.tickets.show', $this->ticket['uuid']);
    }

    private function accepts(User $user, CampaignChannelEnum $channel): bool
    {
        return User::query()->whereKey($user->getKey())->acceptsNotification($channel, NotificationCategoryEnum::Account)->exists();
    }
}
