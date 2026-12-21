<?php

declare(strict_types=1);

namespace App\Support\Tickets;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\ServiceType;
use App\Models\Ticket;
use App\Models\User;
use App\Models\VendorCustomer;
use App\Models\VendorSetting;
use App\Support\Tenancy\VendorSequence;
use Illuminate\Support\Facades\DB;

/**
 * Raising a ticket: find or create the customer by phone, then open the ticket
 * with its items. The number uses the shop's prefix (QZ-000001).
 */
final class TicketIntake
{
    /**
     * @param  array{
     *     customer: array{name: string, phone: string, email?: ?string, preferred_language?: ?string, recording_consent?: bool},
     *     items: list<array<string, mixed>>,
     *     custom_fields?: array<string, mixed>,
     *     intake_note?: ?string,
     *     assigned_to?: ?int,
     *     expected_delivery_on?: ?string,
     *     priority?: ?string
     * }  $data
     */
    public static function raise(ServiceType $type, array $data, User $user): Ticket
    {
        $ticket = DB::transaction(function () use ($type, $data, $user): Ticket {
            $customer = self::customer($data['customer']);

            $ticket = Ticket::query()->create([
                'number' => VendorSequence::formatted('ticket', VendorSetting::current()->ticket_prefix ?: 'QZ'),
                'vendor_customer_id' => $customer->id,
                'service_type_id' => $type->id,
                'status' => TicketStatus::Intake,
                'priority' => $data['priority'] ?? TicketPriority::Normal->value,
                'problem' => '',
                'custom_fields' => CustomFields::answers($type, $data['custom_fields'] ?? []),
                'assigned_to' => $data['assigned_to'] ?? null,
                'created_by' => $user->id,
                'expected_delivery_on' => $data['expected_delivery_on'] ?? null,
            ]);

            foreach ($data['items'] as $index => $item) {
                $ticket->items()->create([...TicketItems::columns($item), 'position' => $index + 1, 'created_by' => $user->id]);
            }

            $ticket->intake_signature = $data['intake_signature'] ?? null;
            TicketItems::syncMirror($ticket);
            $ticket->save();

            $ticket->events()->create([
                'user_id' => $user->id,
                'type' => 'created',
                'to_status' => TicketStatus::Intake->value,
                'note' => $ticket->problem,
            ]);

            // Written at the desk for the team; never shown to the customer.
            if (filled($data['intake_note'] ?? null)) {
                $ticket->events()->create(['user_id' => $user->id, 'type' => 'note', 'note' => $data['intake_note'], 'is_public' => false]);
            }

            return $ticket->refresh();
        });

        TicketNotifier::emailLink($ticket);
        if ($ticket->assigned_to !== null && ($assignee = User::query()->find($ticket->assigned_to)) instanceof User) {
            TicketNotifier::assigned($ticket, $assignee, $user);
        }

        return $ticket;
    }

    /**
     * @param  array{name: string, phone: string, email?: ?string, preferred_language?: ?string, recording_consent?: bool}  $input
     */
    private static function customer(array $input): VendorCustomer
    {
        $customer = VendorCustomer::query()->firstOrNew(['phone' => VendorCustomer::normalisePhone($input['phone'])]);
        $consent = (bool) ($input['recording_consent'] ?? $customer->recording_consent);

        $customer->fill([
            'name' => $input['name'],
            'email' => filled($input['email'] ?? null) ? $input['email'] : $customer->email,
            'preferred_language' => $input['preferred_language'] ?? $customer->preferred_language ?? 'en',
            'recording_consent' => $consent,
            'recording_consent_at' => $consent && ! $customer->recording_consent ? now() : ($consent ? $customer->recording_consent_at : null),
        ])->save();

        return $customer;
    }
}
