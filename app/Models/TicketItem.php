<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\BelongsToVendor;
use App\Traits\HasUuid;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One thing the customer brought in on a ticket. Change items only through
 * {@see \App\Support\Tickets\TicketItems}, which keeps the ticket's copy of the
 * first item in step.
 *
 * @property int $id
 * @property string $uuid
 * @property int $vendor_id
 * @property int $ticket_id
 * @property int $position
 * @property string $item_type
 * @property ?string $brand
 * @property ?string $model
 * @property ?string $identifier
 * @property list<string>|null $accessories
 * @property ?string $condition_notes
 * @property ?string $problem
 * @property ?int $created_by
 */
#[Fillable(['ticket_id', 'position', 'item_type', 'brand', 'model', 'identifier', 'accessories', 'condition_notes', 'problem', 'created_by'])]
final class TicketItem extends Model
{
    use BelongsToVendor, HasUuid, SoftDeletes;

    /**
     * @return BelongsTo<Ticket, $this>
     */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    /** "Laptop · Dell Latitude 5420" */
    public function label(): string
    {
        $name = mb_trim(implode(' ', array_filter([$this->brand, $this->model])));

        return $name === '' ? $this->item_type : "{$this->item_type} · {$name}";
    }

    /**
     * @return array<string, mixed>
     */
    public function toPayload(): array
    {
        return [
            'uuid' => $this->uuid,
            'position' => $this->position,
            'item_type' => $this->item_type,
            'brand' => $this->brand,
            'model' => $this->model,
            'identifier' => $this->identifier,
            'accessories' => $this->accessories ?? [],
            'condition_notes' => $this->condition_notes,
            'problem' => $this->problem,
            'label' => $this->label(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return ['accessories' => 'array', 'position' => 'integer'];
    }
}
