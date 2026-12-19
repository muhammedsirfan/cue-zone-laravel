<?php

declare(strict_types=1);

namespace App\Traits;

use App\Contracts\Entity;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Database\Eloquent\BroadcastsEvents;

/**
 * Broadcasts a model's create/update/delete lifecycle onto its entity's shared
 * private channel, `entity.{entity}` (authorized in routes/channels.php against
 * the entity's read permission).
 *
 * This is the collection-level counterpart to Laravel's per-instance model
 * broadcasting: list screens care that something in the entity changed, not
 * about one row's channel. `XDataTable` subscribes and reloads its deferred
 * prop, so tables stay live without polling.
 *
 * Add the trait and implement `broadcastEntity()`. Events are named by verb
 * alone — the channel already identifies the entity — which keeps subscribers
 * generic. Broadcasting is queued, so a queue worker must be running.
 */
trait BroadcastsToEntity
{
    use BroadcastsEvents;

    abstract public function broadcastEntity(): Entity;

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(string $event): array
    {
        return [new PrivateChannel('entity.'.$this->broadcastEntity()->value)];
    }

    /**
     * Name the event after the lifecycle verb rather than Laravel's default
     * `${ClassBasename}${Event}`, so listeners can subscribe per entity instead
     * of per model class.
     */
    public function broadcastAs(string $event): string
    {
        return $event;
    }

    /**
     * Only the key travels over the wire.
     *
     * Listeners re-fetch through the normal Inertia request, which reapplies
     * the controller's authorization, filters, and column selection. Shipping
     * the whole model instead would push attributes to every subscriber on the
     * channel regardless of what their table is allowed to show.
     *
     * @return array{id: int|string}
     */
    public function broadcastWith(string $event): array
    {
        return ['id' => $this->getKey()];
    }
}
