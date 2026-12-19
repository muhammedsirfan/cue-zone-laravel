<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ServiceDevice;
use App\Models\ServiceTemplate;
use App\Models\VendorCustomer;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ServiceDevice>
 */
final class ServiceDeviceFactory extends Factory
{
    /** Runs inside a vendor context: BelongsToVendor stamps vendor_id. */
    public function definition(): array
    {
        return [
            'vendor_customer_id' => VendorCustomer::factory(),
            'service_template_id' => ServiceTemplate::factory(),
            'code' => 'DEV-'.fake()->unique()->numerify('######'),
            'qr_token' => Str::random(40),
            'label' => fake()->randomElement(['Dell Latitude 5420', 'HP EliteBook 840', 'Lenovo ThinkPad T14']),
            'serial' => Str::upper(Str::random(10)),
            'details' => [],
        ];
    }
}
