<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DiscountType;
use App\Traits\HasStatus;
use App\Traits\HasUuid;
use Carbon\CarbonInterface;
use Database\Factories\OfferFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/**
 * A time-boxed discount on one plan's monthly price (SRS FR-PL-2).
 *
 * @property int $id
 * @property string $uuid
 * @property int $plan_id
 * @property string $name
 * @property DiscountType $discount_type
 * @property string $value
 * @property \Illuminate\Support\Carbon $starts_on
 * @property \Illuminate\Support\Carbon $ends_on
 * @property int $status
 * @property-read Plan $plan
 */
#[\Illuminate\Database\Eloquent\Attributes\Fillable(['plan_id', 'name', 'discount_type', 'value', 'starts_on', 'ends_on', 'status'])]
final class Offer extends Model implements AuditableContract
{
    /** @use HasFactory<OfferFactory> */
    use Auditable, HasFactory, HasStatus, HasUuid, SoftDeletes;

    /**
     * @return BelongsTo<Plan, $this>
     */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function priceFor(Plan $plan): string
    {
        return $this->discount_type->apply((string) $plan->monthly_price, (string) $this->value);
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function runningOn(Builder $query, CarbonInterface $on): void
    {
        $query->where('status', 1)
            ->whereDate('starts_on', '<=', $on)
            ->whereDate('ends_on', '>=', $on);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'discount_type' => DiscountType::class,
            'value' => 'decimal:2',
            'starts_on' => 'date',
            'ends_on' => 'date',
            'status' => 'integer',
        ];
    }
}
