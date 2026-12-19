<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ServiceType;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ServiceType>
 */
final class ServiceTypeFactory extends Factory
{
    /** Runs inside a vendor context: BelongsToVendor stamps vendor_id. */
    public function definition(): array
    {
        $name = fake()->randomElement(['Laptop repair', 'Mobile repair', 'Car service', 'AC service']);

        return [
            'key' => Str::slug($name, '_').'_'.fake()->unique()->numberBetween(1, 99999),
            'name' => $name,
            'description' => fake()->sentence(),
            'item_identifier_label' => 'Serial number',
        ];
    }
}
