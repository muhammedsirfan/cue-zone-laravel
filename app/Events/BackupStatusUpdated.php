<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\User;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/**
 * Realtime status of a user-triggered backup (running → success | failed),
 * pushed to the initiating user's private channel. Broadcasts immediately
 * (ShouldBroadcastNow) so the "running" ping arrives while RunBackupJob is
 * still working, not after it finishes.
 *
 * Concrete example of {@see BroadcastableEvent} — the reusable realtime base.
 */
final class BackupStatusUpdated extends BroadcastableEvent implements ShouldBroadcastNow
{
    public function __construct(
        User $user,
        public readonly string $status,
        public readonly string $message,
    ) {
        $this->toUser($user);
    }

    public function broadcastAs(): string
    {
        return 'BackupStatusUpdated';
    }

    /**
     * @return array{status: string, message: string}
     */
    public function payload(): array
    {
        return [
            'status' => $this->status,
            'message' => $this->message,
        ];
    }
}
