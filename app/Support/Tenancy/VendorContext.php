<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use App\Models\Vendor;
use Closure;

/**
 * The vendor the current request or job acts for.
 *
 * Read by {@see \App\Traits\BelongsToVendor}, which scopes every query on a
 * vendor-owned model to this vendor and stamps it on new rows. With no vendor
 * and outside {@see self::asPlatform()}, vendor-owned models read as empty, so
 * forgetting to set a context fails closed (SRS FR-SEC-1).
 */
final class VendorContext
{
    private ?Vendor $vendor = null;

    private bool $platform = false;

    public function set(?Vendor $vendor): void
    {
        $this->vendor = $vendor;
        $this->platform = false;
    }

    public function clear(): void
    {
        $this->set(null);
    }

    public function vendor(): ?Vendor
    {
        return $this->vendor;
    }

    public function id(): ?int
    {
        return $this->vendor?->id;
    }

    public function hasVendor(): bool
    {
        return $this->vendor instanceof Vendor;
    }

    public function isPlatform(): bool
    {
        return $this->platform;
    }

    /**
     * Run a callback as the given vendor, restoring the previous context after.
     *
     * @template TReturn
     *
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     */
    public function run(Vendor $vendor, Closure $callback): mixed
    {
        return $this->swap($vendor, false, $callback);
    }

    /**
     * Run a callback across every vendor: platform jobs, seeding, and the
     * Super Admin reads FR-SA-4 allows. Keep each use narrow and deliberate.
     *
     * @template TReturn
     *
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     */
    public function asPlatform(Closure $callback): mixed
    {
        return $this->swap(null, true, $callback);
    }

    /**
     * @template TReturn
     *
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     */
    private function swap(?Vendor $vendor, bool $platform, Closure $callback): mixed
    {
        [$previousVendor, $previousPlatform] = [$this->vendor, $this->platform];

        $this->vendor = $vendor;
        $this->platform = $platform;

        try {
            return $callback();
        } finally {
            $this->vendor = $previousVendor;
            $this->platform = $previousPlatform;
        }
    }
}
