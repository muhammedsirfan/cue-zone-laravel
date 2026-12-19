<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\TicketStatus;
use App\Models\ServiceDevice;
use App\Models\Ticket;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Ticket>
 */
final class TicketFactory extends Factory
{
    /** Runs inside a vendor context: BelongsToVendor stamps vendor_id. */
    public function definition(): array
    {
        return [
            'number' => 'TKT-'.fake()->unique()->numerify('######'),
            'service_device_id' => ServiceDevice::factory(),
            'vendor_customer_id' => fn (array $attributes): mixed => ServiceDevice::query()->whereKey($attributes['service_device_id'])->value('vendor_customer_id'),
            'service_template_id' => fn (array $attributes): mixed => ServiceDevice::query()->whereKey($attributes['service_device_id'])->value('service_template_id'),
            'status' => TicketStatus::Received,
            'problem' => fake()->sentence(),
        ];
    }
}
