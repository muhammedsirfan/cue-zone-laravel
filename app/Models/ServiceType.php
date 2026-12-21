<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\BelongsToVendor;
use App\Traits\HasStatus;
use App\Traits\HasUuid;
use Database\Factories\ServiceTypeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/**
 * What a shop services (Laptop repair, Car service…). It names the item
 * identifier and carries the custom fields asked at intake. Switched off, never
 * deleted: old tickets still point at it.
 *
 * @property int $id
 * @property string $uuid
 * @property int $vendor_id
 * @property string $key
 * @property string $name
 * @property ?string $description
 * @property string $item_identifier_label
 * @property int $status
 * @property-read Collection<int, CustomField> $fields
 */
#[Fillable(['key', 'name', 'description', 'item_identifier_label', 'status'])]
final class ServiceType extends Model implements AuditableContract
{
    /** @use HasFactory<ServiceTypeFactory> */
    use Auditable, BelongsToVendor, HasFactory, HasStatus, HasUuid;

    /**
     * This type's own fields, archived ones included.
     *
     * @return HasMany<CustomField, $this>
     */
    public function fields(): HasMany
    {
        return $this->hasMany(CustomField::class)->orderBy('position')->orderBy('id');
    }

    /**
     * Every field a ticket of this type can carry: its own and the shop-wide
     * ones, archived ones included so old answers keep their labels.
     *
     * @return Collection<int, CustomField>
     */
    public function allFields(): Collection
    {
        return CustomField::query()
            ->where(fn (\Illuminate\Contracts\Database\Query\Builder $query) => $query->where('service_type_id', $this->id)->orWhereNull('service_type_id'))
            ->orderByRaw('service_type_id is null desc')->orderBy('position')->orderBy('id')
            ->get();
    }

    /**
     * The fields asked on a new ticket.
     *
     * @return Collection<int, CustomField>
     */
    public function activeFields(): Collection
    {
        return $this->allFields()->filter(fn (CustomField $field): bool => $field->status === 1)->values();
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return ['status' => 'integer', 'label_default' => 'array'];
    }
}
