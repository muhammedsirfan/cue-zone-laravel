<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\BelongsToVendor;
use Illuminate\Database\Eloquent\Model;
use LogicException;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

final class CustomerInvoice extends Model implements AuditableContract
{
    use Auditable, BelongsToVendor;

    protected $auditInclude = ['id', 'number', 'total', 'active', 'cancelled_at'];

    protected function casts(): array
    {
        return ['document' => 'array', 'active' => 'boolean', 'cancelled_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(function (self $invoice): void {
            $allowed = ['active', 'cancelled_at', 'cancelled_by', 'reason', 'updated_at'];
            if (! $invoice->getOriginal('active') || $invoice->active !== null
                || ! $invoice->cancelled_at || ! $invoice->cancelled_by || blank($invoice->reason)
                || array_diff(array_keys($invoice->getDirty()), $allowed)) {
                throw new LogicException('An issued invoice can only be cancelled.');
            }
        });
        static::deleting(fn () => throw new LogicException('Invoices cannot be deleted.'));
    }
}
