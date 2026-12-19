<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\BelongsToVendor;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of a ticket's timeline. Append-only.
 *
 * @property int $id
 * @property int $vendor_id
 * @property int $ticket_id
 * @property ?int $user_id
 * @property string $type
 * @property ?string $from_status
 * @property ?string $to_status
 * @property ?string $note
 * @property bool $is_public
 * @property array<string, mixed>|null $data
 * @property ?\Carbon\CarbonInterface $created_at
 * @property-read ?User $user
 */
#[Fillable(['ticket_id', 'user_id', 'type', 'from_status', 'to_status', 'note', 'is_public', 'idempotency_key', 'data'])]
final class TicketEvent extends Model
{
    use BelongsToVendor;

    public const null UPDATED_AT = null;

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return ['data' => 'array', 'is_public' => 'boolean'];
    }
}
