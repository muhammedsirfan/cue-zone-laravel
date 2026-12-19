<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\VendorStatus;
use App\Traits\HasUuid;
use Database\Factories\VendorFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/**
 * A service centre using QUE ZONE: the tenant. Everything a vendor owns carries
 * its `vendor_id` and is kept apart by the BelongsToVendor scope.
 *
 * @property int $id
 * @property string $uuid
 * @property string $name
 * @property string $slug
 * @property VendorStatus $status
 * @property string $country_code
 * @property string $currency
 * @property string $timezone
 * @property string $locale
 * @property ?string $suspended_reason
 * @property ?int $industry_id
 * @property ?string $contact_name
 * @property ?string $email
 * @property ?string $phone
 * @property ?string $address
 * @property-read ?Industry $industry
 * @property-read ?Subscription $subscription
 */
#[\Illuminate\Database\Eloquent\Attributes\Fillable([
    'name',
    'slug',
    'status',
    'country_code',
    'currency',
    'timezone',
    'locale',
    'suspended_reason',
    'industry_id',
    'contact_name',
    'email',
    'phone',
    'address',
])]
final class Vendor extends Model implements AuditableContract
{
    /** @use HasFactory<VendorFactory> */
    use Auditable, HasFactory, HasUuid, SoftDeletes;

    /**
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * @return BelongsTo<Industry, $this>
     */
    public function industry(): BelongsTo
    {
        return $this->belongsTo(Industry::class)->withTrashed();
    }

    /**
     * @return HasOne<Subscription, $this>
     */
    public function subscription(): HasOne
    {
        return $this->hasOne(Subscription::class);
    }

    /**
     * @return HasMany<SubscriptionPayment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(SubscriptionPayment::class);
    }

    public function isActive(): bool
    {
        return $this->status === VendorStatus::Active;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => VendorStatus::class,
        ];
    }
}
