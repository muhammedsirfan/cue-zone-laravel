<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AccessScope;
use App\Enums\VendorPermission;
use App\Traits\BelongsToVendor;
use App\Traits\HasUuid;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/**
 * A job role a vendor defines for its own staff (Receptionist, Technician…).
 *
 * @property int $id
 * @property string $uuid
 * @property int $vendor_id
 * @property string $name
 * @property ?string $description
 * @property array<string, string> $permissions
 */
#[Fillable(['name', 'description', 'permissions'])]
final class VendorRole extends Model implements AuditableContract
{
    use Auditable, BelongsToVendor, HasUuid;

    /**
     * @return HasMany<VendorStaff, $this>
     */
    public function staff(): HasMany
    {
        return $this->hasMany(VendorStaff::class);
    }

    public function scopeFor(VendorPermission $permission): AccessScope
    {
        $scope = AccessScope::tryFrom($this->permissions[$permission->value] ?? '') ?? AccessScope::None;

        return in_array($scope, $permission->scopes(), true) ? $scope : AccessScope::None;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['permissions' => 'array'];
    }
}
