<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\User;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Base for realtime events targeting one or more users' private channels
 * (`App.Models.User.{id}`, authorized in routes/channels.php).
 *
 * Extend it, target recipients with `toUser()`, then implement `broadcastAs()`
 * and `payload()`. The frontend listens with `useUserChannel()`. Broadcasting is
 * queued, so a queue worker must be running.
 */
abstract class BroadcastableEvent implements ShouldBroadcast
{
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    /**
     * The user ids whose private channels this event broadcasts on.
     *
     * @var list<int>
     */
    protected array $recipientIds = [];

    /**
     * The event name the frontend listens for (Echo strips the namespace).
     */
    abstract public function broadcastAs(): string;

    /**
     * The payload delivered to listeners.
     *
     * @return array<string, mixed>
     */
    abstract public function payload(): array;

    /**
     * Target the given user(s)' private channel(s). Chainable.
     *
     * @param  User|int|iterable<User|int>  $users
     */
    final public function toUser(User|int|iterable $users): static
    {
        $users = is_iterable($users) ? $users : [$users];

        foreach ($users as $user) {
            $id = $user instanceof User ? $user->id : (int) $user;

            if (! in_array($id, $this->recipientIds, true)) {
                $this->recipientIds[] = $id;
            }
        }

        return $this;
    }

    /**
     * The private channels this event broadcasts on.
     *
     * @return list<PrivateChannel>
     */
    final public function broadcastOn(): array
    {
        return array_map(
            static fn (int $id): PrivateChannel => new PrivateChannel("App.Models.User.{$id}"),
            $this->recipientIds,
        );
    }

    /**
     * @return array<string, mixed>
     */
    final public function broadcastWith(): array
    {
        return $this->payload();
    }
}
