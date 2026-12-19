<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ErasureRequestStatusEnum;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A customer's request to be erased, waiting for an operator.
 *
 * @property CarbonImmutable $requested_at
 * @property CarbonImmutable|null $processed_at
 *
 * @mixin IdeHelperCustomerErasureRequest
 */
#[Fillable([
    'customer_id',
    'status',
    'requested_at',
    'processed_at',
])]
#[\Illuminate\Database\Eloquent\Attributes\WithoutTimestamps]
final class CustomerErasureRequest extends Model
{
    /**
     * Includes trashed customers: an erased customer is soft deleted, and its
     * request still has to resolve to it.
     *
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    /** @param  Builder<self>  $query */
    #[Scope]
    protected function pending(Builder $query): void
    {
        $query->where('status', ErasureRequestStatusEnum::Pending->value);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => ErasureRequestStatusEnum::class,
            'requested_at' => 'datetime',
            'processed_at' => 'datetime',
        ];
    }
}
