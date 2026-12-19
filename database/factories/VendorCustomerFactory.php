<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\VendorCustomer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<VendorCustomer>
 */
final class VendorCustomerFactory extends Factory
{
    /** Runs inside a vendor context: BelongsToVendor stamps vendor_id. */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'phone' => '+9715'.fake()->unique()->numerify('########'),
            'email' => fake()->safeEmail(),
        ];
    }
}
