<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells the user who triggered a backup how it ended.
 *
 * This is the durable, user-addressed counterpart to
 * {@see \App\Events\BackupStatusUpdated}: that event streams transient progress
 * to whoever is sitting on the Backups screen, whereas this notification is
 * delivered to the user wherever they are in the app, via Laravel's `broadcast`
 * channel on `App.Models.User.{id}` (authorized in routes/channels.php).
 *
 * The frontend picks it up with `useUserNotification` from `@/hooks/use-realtime`.
 * Add `'mail'` to {@see self::via()} to also email the outcome.
 */
final class BackupCompleted extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly bool $successful,
        public readonly string $message,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['broadcast'];
    }

    /**
     * The name the frontend filters on. Kept dot-free so Echo does not treat it
     * as a namespaced class name.
     */
    public function broadcastType(): string
    {
        return 'BackupCompleted';
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage([
            'status' => $this->successful ? 'success' : 'failed',
            'message' => $this->message,
            'action' => [
                'label' => 'View backups',
                'url' => route('backups.edit'),
            ],
        ]);
    }
}
