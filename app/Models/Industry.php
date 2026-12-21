<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\HasStatus;
use App\Traits\HasUuid;
use Database\Factories\IndustryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/**
 * A business type vendors are onboarded under (platform data, not vendor-owned).
 *
 * @property int $id
 * @property string $uuid
 * @property string $name
 * @property ?string $description
 * @property int $status
 */
#[\Illuminate\Database\Eloquent\Attributes\Fillable(['name', 'description', 'status'])]
final class Industry extends Model implements AuditableContract
{
    /** @use HasFactory<IndustryFactory> */
    use Auditable, HasFactory, HasStatus, HasUuid, SoftDeletes;

    /**
     * @return HasMany<Vendor, $this>
     */
    public function vendors(): HasMany
    {
        return $this->hasMany(Vendor::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['status' => 'integer', 'starter' => 'array'];
    }
}
