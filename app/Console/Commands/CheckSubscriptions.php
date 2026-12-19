<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Vendor;
use App\Support\Billing\Billing;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Date;

#[Signature('vendors:check-subscriptions')]
#[Description('Update every vendor\'s billing status and send due, overdue and suspension reminders')]
final class CheckSubscriptions extends Command
{
    public function handle(): int
    {
        $today = Date::today();
        $checked = 0;

        Vendor::query()->with('subscription')->has('subscription')->chunkById(200, function ($vendors) use ($today, &$checked): void {
            foreach ($vendors as $vendor) {
                Billing::refresh($vendor, $today);
                $checked++;
            }
        });

        $this->info("Checked {$checked} vendor(s).");

        return self::SUCCESS;
    }
}
