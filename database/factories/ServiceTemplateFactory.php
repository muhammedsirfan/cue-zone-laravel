<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ServiceTemplate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ServiceTemplate>
 */
final class ServiceTemplateFactory extends Factory
{
    /** Runs inside a vendor context: BelongsToVendor stamps vendor_id. */
    public function definition(): array
    {
        return [
            'name' => fake()->randomElement(['Laptop Repair', 'Mobile Repair', 'Car Service', 'AC Service']),
            'description' => fake()->sentence(),
        ];
    }
}
