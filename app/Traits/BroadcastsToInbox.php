<?php

declare(strict_types=1);

namespace App\Traits;

use App\Models\User;
use App\Support\Notifications\Channels\InboxBroadcastChannel;
use Illuminate\Notifications\Messages\BroadcastMessage;

/**
 * Stores the notification in the in-app list and, for a staff user, also pushes
 * it live to their own private channel so the bell updates without waiting for
 * its poll. The payload is what the inbox shows. Customers have no private
 * channel, so they only get the stored row.
 *
 * Needs `toArray()` on the using class.
 */
trait BroadcastsToInbox
{
    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return $notifiable instanceof User ? ['database', InboxBroadcastChannel::class] : ['database'];
    }

    /**
     * Dot-free so Echo does not treat it as a namespaced class name.
     */
    public function broadcastType(): string
    {
        return 'InboxNotification';
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage($this->toArray($notifiable));
    }
}
