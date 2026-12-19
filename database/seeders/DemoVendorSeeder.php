<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\ProjectRole;
use App\Enums\VendorStatus;
use App\Models\Plan;
use App\Models\User;
use App\Models\Vendor;
use App\Support\Billing\Billing;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Two sample vendors for local testing, one per launch market, each with its
 * own Vendor Admin. Runs only outside production.
 */
final class DemoVendorSeeder extends Seeder
{
    public const string PASSWORD = 'Password@123';

    /** @var list<array{vendor: array<string, string>, admin: array{name: string, email: string}}> */
    private const array VENDORS = [
        [
            'vendor' => ['name' => 'Al Noor Mobile Repair', 'slug' => 'al-noor-mobile-repair', 'country_code' => 'AE', 'currency' => 'AED', 'timezone' => 'Asia/Dubai'],
            'admin' => ['name' => 'Ahmed (Al Noor)', 'email' => 'admin@alnoor.test'],
        ],
        [
            'vendor' => ['name' => 'Speedy Auto Service', 'slug' => 'speedy-auto-service', 'country_code' => 'IN', 'currency' => 'INR', 'timezone' => 'Asia/Kolkata'],
            'admin' => ['name' => 'Priya (Speedy Auto)', 'email' => 'admin@speedyauto.test'],
        ],
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            return;
        }

        foreach (self::VENDORS as $sample) {
            $vendor = Vendor::query()->updateOrCreate(
                ['slug' => $sample['vendor']['slug']],
                [...$sample['vendor'], 'status' => VendorStatus::Active],
            );

            $admin = User::query()->firstOrNew(['email' => $sample['admin']['email']]);
            $admin->forceFill([
                'name' => $sample['admin']['name'],
                'password' => Hash::make(self::PASSWORD),
                'status' => 1,
                'email_verified_at' => now(),
                'vendor_id' => $vendor->id,
            ])->save();

            $admin->syncRoles([ProjectRole::VendorAdmin->value]);

            if (! $vendor->subscription()->exists()) {
                $plan = Plan::query()->where('name', 'Standard')->firstOrFail();

                $vendor->subscription()->create([
                    'plan_id' => $plan->id,
                    'monthly_amount' => $plan->monthly_price,
                    'currency' => $plan->currency,
                    'starts_on' => today()->subMonth(),
                    'renews_on' => today()->addDays(5),
                    'grace_days' => 7,
                ]);
                Billing::refresh($vendor->load('subscription'), today(), notify: false);
            }
        }
    }
}
