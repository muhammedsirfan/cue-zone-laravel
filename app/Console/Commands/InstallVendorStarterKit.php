<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Vendor;
use App\Support\Tenancy\VendorStarterKit;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Gives vendors onboarded before the starter kit existed their default roles and service type. */
#[Signature('vendors:starter-kit {vendor? : Vendor uuid; every vendor when omitted}')]
#[Description('Add an industry service type to vendors that have none')]
final class InstallVendorStarterKit extends Command
{
    public function handle(): int
    {
        $query = Vendor::query()->with('industry');

        if ($this->argument('vendor') !== null) {
            $query->where('uuid', $this->argument('vendor'));
        }

        $count = 0;
        $query->each(function (Vendor $vendor) use (&$count): void {
            VendorStarterKit::install($vendor);
            $count++;
        });

        $this->components->info("Starter kit checked for {$count} vendor(s).");

        return self::SUCCESS;
    }
}
