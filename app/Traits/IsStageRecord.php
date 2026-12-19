<?php

declare(strict_types=1);

namespace App\Traits;

use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What the stage records share. They are append-only, so they have no
 * `updated_at` and nothing in the app edits one.
 *
 * @property int $id
 * @property string $uuid
 * @property int $vendor_id
 * @property int $ticket_id
 * @property int $stage_seq
 * @property ?int $created_by
 * @property ?\Carbon\CarbonInterface $created_at
 * @property-read ?User $author
 */
trait IsStageRecord
{
    use BelongsToVendor, HasUuid;

    public function getUpdatedAtColumn(): ?string
    {
        return null;
    }

    /**
     * @return BelongsTo<Ticket, $this>
     */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
