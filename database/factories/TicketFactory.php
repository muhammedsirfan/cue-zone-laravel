<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\TicketStatus;
use App\Models\ServiceType;
use App\Models\Ticket;
use App\Models\TicketItem;
use App\Models\VendorCustomer;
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
            'number' => 'QZ-'.fake()->unique()->numerify('######'),
            'vendor_customer_id' => VendorCustomer::factory(),
            'service_type_id' => ServiceType::factory(),
            'status' => TicketStatus::Intake,
            'problem' => fake()->sentence(),
            'item_summary' => 'Laptop · Dell Latitude 5420',
        ];
    }

    /** Every ticket has at least one item, as intake guarantees. */
    public function configure(): static
    {
        return $this->afterCreating(function (Ticket $ticket): void {
            TicketItem::query()->create([
                'ticket_id' => $ticket->id,
                'position' => 1,
                'item_type' => 'Laptop',
                'brand' => 'Dell',
                'model' => 'Latitude 5420',
                'problem' => $ticket->problem,
            ]);
        });
    }
}
