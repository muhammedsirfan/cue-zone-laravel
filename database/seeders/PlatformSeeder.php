<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Industry;
use App\Models\Plan;
use Illuminate\Database\Seeder;

/** Starting industries and plans; the Super Admin edits them from the portal. */
final class PlatformSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['Laptop & computer repair', 'Mobile phone repair', 'Vehicle workshop', 'Home appliances', 'Electronics repair'] as $name) {
            Industry::query()->firstOrCreate(['name' => $name], ['status' => 1]);
        }

        $plans = [
            ['name' => 'Starter', 'monthly_price' => '149.00', 'max_users' => 3, 'max_roles' => 3, 'trial_days' => 14, 'features' => ['sms']],
            ['name' => 'Standard', 'monthly_price' => '249.00', 'max_users' => 10, 'max_roles' => 6, 'trial_days' => 0, 'features' => ['sms', 'whatsapp', 'reports']],
            ['name' => 'Pro', 'monthly_price' => '449.00', 'max_users' => 30, 'max_roles' => 15, 'trial_days' => 0, 'features' => ['sms', 'whatsapp', 'reports', 'custom_branding']],
        ];

        foreach ($plans as $plan) {
            Plan::query()->firstOrCreate(['name' => $plan['name']], [...$plan, 'currency' => 'AED', 'status' => 1]);
        }
    }
}
