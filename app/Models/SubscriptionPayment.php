<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Traits\HasUuid;
use Carbon\CarbonInterface;
use Database\Factories\SubscriptionPaymentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/**
 * One month of a vendor's subscription paid. Recorded by the Super Admin in
 * Phase 1 ("Mark as paid"); written by the gateway later.
 *
 * @property int $id
 * @property string $uuid
 * @property int $vendor_id
 * @property int $subscription_id
 * @property string $receipt_number
 * @property string $amount
 * @property string $currency
 * @property CarbonInterface $paid_on
 * @property PaymentMethod $method
 * @property ?string $reference
 * @property ?string $gateway_reference
 * @property CarbonInterface $period_from
 * @property CarbonInterface $period_to
 * @property ?string $notes
 * @property ?int $recorded_by
 * @property-read Vendor $vendor
 * @property-read ?User $recorder
 * @property-read Subscription $subscription
 */
#[\Illuminate\Database\Eloquent\Attributes\Fillable(['vendor_id', 'subscription_id', 'receipt_number', 'amount', 'currency', 'paid_on', 'method', 'reference', 'gateway_reference', 'period_from', 'period_to', 'notes', 'recorded_by'])]
final class SubscriptionPayment extends Model implements AuditableContract
{
    /** @use HasFactory<SubscriptionPaymentFactory> */
    use Auditable, HasFactory, HasUuid;

    /**
     * @return BelongsTo<Vendor, $this>
     */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Subscription, $this>
     */
    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'paid_on' => 'date',
            'method' => PaymentMethod::class,
            'period_from' => 'date',
            'period_to' => 'date',
        ];
    }
}
