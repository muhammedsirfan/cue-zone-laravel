<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\FieldScope;
use App\Traits\BelongsToVendor;
use App\Traits\HasStatus;
use App\Traits\HasUuid;
use Database\Factories\ServiceTemplateFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/**
 * A vendor's intake form for one kind of job (Laptop Repair, Car Service…).
 * Customer name, phone and email are fixed; everything else is a custom field.
 *
 * @property int $id
 * @property string $uuid
 * @property int $vendor_id
 * @property string $name
 * @property ?string $description
 * @property int $status
 * @property-read \Illuminate\Database\Eloquent\Collection<int, TemplateField> $fields
 */
#[Fillable(['name', 'description', 'status'])]
final class ServiceTemplate extends Model implements AuditableContract
{
    /** @use HasFactory<ServiceTemplateFactory> */
    use Auditable, BelongsToVendor, HasFactory, HasStatus, HasUuid, SoftDeletes;

    /**
     * @return HasMany<TemplateField, $this>
     */
    public function fields(): HasMany
    {
        return $this->hasMany(TemplateField::class)->orderBy('position')->orderBy('id');
    }

    /**
     * @return Collection<int, TemplateField>
     */
    public function fieldsFor(FieldScope $scope): Collection
    {
        return $this->fields->filter(fn (TemplateField $field): bool => $field->scope === $scope)->values();
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return ['status' => 'integer'];
    }
}
