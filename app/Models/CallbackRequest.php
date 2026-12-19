<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\BelongsToVendor;
use App\Traits\HasUuid;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A customer's request to be rung back about a ticket (SRS FR-AI-7).
 *
 * @property int $id
 * @property string $uuid
 * @property int $vendor_id
 * @property int $ticket_id
 * @property string $source
 * @property ?string $note
 * @property ?CarbonInterface $handled_at
 * @property ?int $handled_by
 * @property ?CarbonInterface $created_at
 * @property-read Ticket $ticket
 * @property-read ?User $handler
 */
#[Fillable(['ticket_id', 'source', 'note', 'handled_at', 'handled_by'])]
final class CallbackRequest extends Model
{
    use BelongsToVendor, HasUuid;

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
    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }

    public function isOpen(): bool
    {
        return $this->handled_at === null;
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    #[Scope]
    protected function open(Builder $query): Builder
    {
        return $query->whereNull('handled_at');
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return ['handled_at' => 'datetime'];
    }
}
