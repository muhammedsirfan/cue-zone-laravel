<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\FieldType;
use App\Traits\BelongsToVendor;
use App\Traits\HasUuid;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An extra question on a ticket. Its key and type never change; archive it
 * (status 0) instead of deleting, so old tickets keep the label.
 *
 * @property int $id
 * @property string $uuid
 * @property int $vendor_id
 * @property ?int $service_type_id
 * @property string $label
 * @property string $key
 * @property FieldType $type
 * @property bool $is_required
 * @property bool $is_public
 * @property list<string>|null $options
 * @property ?string $help
 * @property int $position
 * @property int $status
 */
#[Fillable(['vendor_id', 'service_type_id', 'label', 'key', 'type', 'is_required', 'is_public', 'options', 'help', 'position', 'status'])]
final class CustomField extends Model
{
    use BelongsToVendor, HasUuid;

    /**
     * @return BelongsTo<ServiceType, $this>
     */
    public function serviceType(): BelongsTo
    {
        return $this->belongsTo(ServiceType::class);
    }

    /**
     * @return list<mixed>
     */
    public function rules(): array
    {
        return $this->type->rules($this->is_required, $this->options ?? []);
    }

    /**
     * @return array<string, mixed>
     */
    public function toSchema(): array
    {
        return [
            'uuid' => $this->uuid,
            'key' => $this->key,
            'label' => $this->label,
            'type' => $this->type->value,
            'is_required' => $this->is_required,
            'is_public' => $this->is_public,
            'options' => $this->options ?? [],
            'help' => $this->help,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'type' => FieldType::class,
            'is_required' => 'boolean',
            'is_public' => 'boolean',
            'options' => 'array',
            'position' => 'integer',
            'status' => 'integer',
        ];
    }
}
