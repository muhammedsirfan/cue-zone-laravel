<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\DiscountType;
use App\Models\Offer;
use App\Models\Plan;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Offer>
 */
final class OfferFactory extends Factory
{
    /** @return array<model-property<Offer>, mixed> */
    public function definition(): array
    {
        return [
            'plan_id' => Plan::factory(),
            'name' => 'Launch offer',
            'discount_type' => DiscountType::Percent,
            'value' => '20.00',
            'starts_on' => now()->subDay()->toDateString(),
            'ends_on' => now()->addMonth()->toDateString(),
            'status' => 1,
        ];
    }
}
