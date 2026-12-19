<?php

declare(strict_types=1);

namespace App\Traits;

use App\Models\Vendor;
use App\Support\Tenancy\VendorContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * For models owned by one vendor: the wall that keeps vendors apart (SRS FR-SEC-1).
 *
 * Every query is scoped to the current vendor in {@see VendorContext}. With no
 * vendor set, the model reads as empty unless the code runs inside
 * {@see VendorContext::asPlatform()}, so a forgotten context fails closed. New
 * rows get the current vendor stamped on them, and a row can be neither created
 * for nor moved to another vendor while a vendor context is set.
 *
 * Raw `DB::table()` queries bypass this scope: on a vendor-owned table, always
 * go through the model.
 *
 * @mixin Model
 */
trait BelongsToVendor
{
    public static function bootBelongsToVendor(): void
    {
        static::addGlobalScope('vendor', function (Builder $query): void {
            $context = app(VendorContext::class);
            $vendorId = $context->id();

            if ($vendorId !== null) {
                $query->where($query->qualifyColumn('vendor_id'), $vendorId);

                return;
            }

            if (! $context->isPlatform()) {
                $query->whereRaw('1 = 0');
            }
        });

        static::creating(function (Model $model): void {
            $vendorId = app(VendorContext::class)->id();

            if ($model->getAttribute('vendor_id') === null) {
                $model->setAttribute('vendor_id', $vendorId
                    ?? throw new LogicException('A '.class_basename($model).' cannot be created without a vendor context.'));

                return;
            }

            self::refuseOtherVendor($model, $vendorId);
        });

        static::updating(function (Model $model): void {
            if ($model->isDirty('vendor_id')) {
                self::refuseOtherVendor($model, app(VendorContext::class)->id());
            }
        });
    }

    /**
     * @return BelongsTo<Vendor, $this>
     */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    private static function refuseOtherVendor(Model $model, ?int $vendorId): void
    {
        if ($vendorId !== null && (int) $model->getAttribute('vendor_id') !== $vendorId) {
            throw new LogicException('A '.class_basename($model).' cannot be written for another vendor.');
        }
    }
}
