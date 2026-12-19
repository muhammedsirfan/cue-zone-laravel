<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\BelongsToVendor;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A staff login's place in its vendor: job role, title and phone.
 *
 * @property int $id
 * @property int $vendor_id
 * @property int $user_id
 * @property ?int $vendor_role_id
 * @property ?string $job_title
 * @property ?string $phone
 * @property-read User $user
 * @property-read ?VendorRole $role
 */
#[Fillable(['user_id', 'vendor_role_id', 'job_title', 'phone'])]
#[Table(name: 'vendor_staff')]
final class VendorStaff extends Model
{
    use BelongsToVendor;

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<VendorRole, $this>
     */
    public function role(): BelongsTo
    {
        return $this->belongsTo(VendorRole::class, 'vendor_role_id');
    }
}
