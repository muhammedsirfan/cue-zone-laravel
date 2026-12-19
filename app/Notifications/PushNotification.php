<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Support\Fcm\PushMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use NotificationChannels\Fcm\FcmChannel;
use NotificationChannels\Fcm\FcmMessage;

/**
 * A one-off transactional push to a single user, across every device they have
 * not muted. Routed by {@see \App\Models\User::routeNotificationForFcm()}.
 * Campaign sends bypass this and use {@see \App\Support\Fcm\FcmService}.
 */
final class PushNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly PushMessage $message) {}

    /**
     * @return array<int, class-string>
     */
    public function via(object $notifiable): array
    {
        return [FcmChannel::class];
    }

    public function toFcm(object $notifiable): FcmMessage
    {
        // Data-only, matching PushMessage::toCloudMessage().
        return FcmMessage::create()->data($this->message->toDataPayload());
    }
}
