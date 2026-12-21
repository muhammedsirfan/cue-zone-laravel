<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PlanFeature;
use App\Traits\HasStatus;
use App\Traits\HasUuid;
use Carbon\CarbonInterface;
use Database\Factories\PlanFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/**
 * A subscription plan with a fixed monthly price (SRS FR-PL-1).
 *
 * @property int $id
 * @property string $uuid
 * @property string $name
 * @property ?string $description
 * @property string $monthly_price
 * @property string $currency
 * @property int $max_users
 * @property int $max_roles
 * @property int $trial_days
 * @property list<string>|null $features
 * @property int $status
 */
#[\Illuminate\Database\Eloquent\Attributes\Fillable(['name', 'description', 'monthly_price', 'currency', 'max_users', 'max_roles', 'trial_days', 'features', 'status'])]
final class Plan extends Model implements AuditableContract
{
    /** @use HasFactory<PlanFactory> */
    use Auditable, HasFactory, HasStatus, HasUuid, SoftDeletes;

    /**
     * @return HasMany<Offer, $this>
     */
    public function offers(): HasMany
    {
        return $this->hasMany(Offer::class);
    }

    /**
     * @return HasMany<Subscription, $this>
     */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    public function hasFeature(PlanFeature $feature): bool
    {
        return $feature->isAvailable() && in_array($feature->value, $this->features ?? [], true);
    }

    /** The offer running on the given day, if any (the newest one wins). */
    public function activeOffer(CarbonInterface $on): ?Offer
    {
        return $this->offers()->runningOn($on)->latest('id')->first();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'monthly_price' => 'decimal:2',
            'max_users' => 'integer',
            'max_roles' => 'integer',
            'trial_days' => 'integer',
            'staff_bands' => 'array',
            'features' => 'array',
            'status' => 'integer',
        ];
    }
}
