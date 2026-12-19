<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\HasUuid;
use Carbon\CarbonInterface;
use Database\Factories\SubscriptionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/**
 * A vendor's plan and the monthly charge agreed at onboarding. Platform data:
 * the Super Admin manages it, the Vendor Admin only reads their own.
 *
 * @property int $id
 * @property string $uuid
 * @property int $vendor_id
 * @property int $plan_id
 * @property ?int $offer_id
 * @property string $monthly_amount
 * @property string $currency
 * @property CarbonInterface $starts_on
 * @property ?CarbonInterface $trial_ends_on
 * @property CarbonInterface $renews_on
 * @property int $grace_days
 * @property ?string $last_alert
 * @property-read Vendor $vendor
 * @property-read Plan $plan
 * @property-read ?Offer $offer
 */
#[\Illuminate\Database\Eloquent\Attributes\Fillable(['vendor_id', 'plan_id', 'offer_id', 'monthly_amount', 'currency', 'starts_on', 'trial_ends_on', 'renews_on', 'grace_days', 'last_alert'])]
final class Subscription extends Model implements AuditableContract
{
    /** @use HasFactory<SubscriptionFactory> */
    use Auditable, HasFactory, HasUuid;

    /**
     * @return BelongsTo<Vendor, $this>
     */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /**
     * @return BelongsTo<Plan, $this>
     */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Offer, $this>
     */
    public function offer(): BelongsTo
    {
        return $this->belongsTo(Offer::class)->withTrashed();
    }

    /**
     * @return HasMany<SubscriptionPayment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(SubscriptionPayment::class);
    }

    public function isInTrial(CarbonInterface $today): bool
    {
        return $this->trial_ends_on !== null && $today->lte($this->trial_ends_on);
    }

    /** The last day the vendor may stay unpaid before suspension. */
    public function graceEndsOn(): CarbonInterface
    {
        return $this->renews_on->copy()->addDays($this->grace_days);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'monthly_amount' => 'decimal:2',
            'starts_on' => 'date',
            'trial_ends_on' => 'date',
            'renews_on' => 'date',
            'grace_days' => 'integer',
        ];
    }
}
