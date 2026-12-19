<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Vendor;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Subscription>
 */
final class SubscriptionFactory extends Factory
{
    /** @return array<model-property<Subscription>, mixed> */
    public function definition(): array
    {
        return [
            'vendor_id' => Vendor::factory(),
            'plan_id' => Plan::factory(),
            'monthly_amount' => '249.00',
            'currency' => 'AED',
            'starts_on' => now()->subMonth()->toDateString(),
            'renews_on' => now()->addDays(20)->toDateString(),
            'grace_days' => 7,
        ];
    }
}
