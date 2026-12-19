<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Gap-tolerant running numbers per vendor (DEV-000001, TKT-000001). Must run
 * inside the caller's transaction: the row lock holds until it commits, so two
 * counters never hand out the same number.
 */
final class VendorSequence
{
    public static function next(string $name): int
    {
        $vendorId = app(VendorContext::class)->id() ?? throw new LogicException('A sequence needs a vendor context.');

        // Raw table, so the vendor filter is explicit (BelongsToVendor does not apply here).
        DB::table('vendor_sequences')->insertOrIgnore(['vendor_id' => $vendorId, 'name' => $name, 'last_value' => 0]);

        $row = DB::table('vendor_sequences')->where('vendor_id', $vendorId)->where('name', $name)->lockForUpdate()->first();
        $next = (int) $row->last_value + 1;

        DB::table('vendor_sequences')->where('id', $row->id)->update(['last_value' => $next]);

        return $next;
    }

    public static function formatted(string $name, string $prefix): string
    {
        return sprintf('%s-%06d', $prefix, self::next($name));
    }
}
