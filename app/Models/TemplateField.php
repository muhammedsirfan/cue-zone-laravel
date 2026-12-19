<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\FieldScope;
use App\Enums\FieldType;
use App\Traits\BelongsToVendor;
use App\Traits\HasUuid;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $uuid
 * @property int $vendor_id
 * @property int $service_template_id
 * @property string $label
 * @property string $key
 * @property FieldType $type
 * @property FieldScope $scope
 * @property bool $is_required
 * @property list<string>|null $options
 * @property ?string $help
 * @property int $position
 */
#[Fillable(['vendor_id', 'service_template_id', 'label', 'key', 'type', 'scope', 'is_required', 'options', 'help', 'position'])]
final class TemplateField extends Model
{
    use BelongsToVendor, HasUuid;

    /**
     * @return BelongsTo<ServiceTemplate, $this>
     */
    public function template(): BelongsTo
    {
        return $this->belongsTo(ServiceTemplate::class, 'service_template_id');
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
            'scope' => $this->scope->value,
            'is_required' => $this->is_required,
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
            'scope' => FieldScope::class,
            'is_required' => 'boolean',
            'options' => 'array',
            'position' => 'integer',
        ];
    }
}
