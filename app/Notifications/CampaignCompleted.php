<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells the operator who sent a push campaign how it went. Broadcast-only,
 * mirroring {@see BackupCompleted}.
 */
final class CampaignCompleted extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly bool $successful,
        public readonly string $message,
        public readonly string $campaignUuid,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['broadcast'];
    }

    /**
     * Dot-free so Echo does not treat it as a namespaced class name.
     */
    public function broadcastType(): string
    {
        return 'CampaignCompleted';
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage([
            'status' => $this->successful ? 'success' : 'failed',
            'message' => $this->message,
            'action' => [
                'label' => 'View campaign',
                'url' => route('admin.notifications.show', $this->campaignUuid),
            ],
        ]);
    }
}
