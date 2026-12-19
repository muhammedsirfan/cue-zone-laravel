<?php

declare(strict_types=1);

namespace App\Support\Tickets;

use App\Enums\FieldScope;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\ServiceDevice;
use App\Models\ServiceTemplate;
use App\Models\Ticket;
use App\Models\User;
use App\Models\VendorCustomer;
use App\Support\Tenancy\VendorAccess;
use App\Support\Tenancy\VendorSequence;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Raising a ticket (SRS FR-TK-1): find or create the customer by phone, find or
 * create the device, then open the visit. A device may have only one open
 * ticket; the Vendor Admin may override that.
 */
final class TicketIntake
{
    /**
     * @param  array{
     *     customer: array{name: string, phone: string, email?: ?string},
     *     device_id?: ?string,
     *     device?: array<string, mixed>,
     *     visit?: array<string, mixed>,
     *     problem: string,
     *     assigned_to?: ?int,
     *     expected_delivery_on?: ?string,
     *     priority?: ?string,
     *     allow_second_open?: bool
     * }  $data
     */
    public static function raise(ServiceTemplate $template, array $data, User $user): Ticket
    {
        $ticket = DB::transaction(function () use ($template, $data, $user): Ticket {
            $customer = self::customer($data['customer']);
            $device = self::device($template, $customer, $data);

            $open = $device->openTicket();
            if ($open instanceof Ticket && (! ($data['allow_second_open'] ?? false) || ! VendorAccess::isVendorAdmin($user))) {
                throw ValidationException::withMessages([
                    'device_id' => "This device already has an open ticket ({$open->number}). Close it first, or ask the Vendor Admin to override.",
                ]);
            }

            $ticket = Ticket::query()->create([
                'number' => VendorSequence::formatted('ticket', 'TKT'),
                'service_device_id' => $device->id,
                'vendor_customer_id' => $customer->id,
                'service_template_id' => $template->id,
                'status' => TicketStatus::Intake,
                'priority' => $data['priority'] ?? TicketPriority::Normal->value,
                'problem' => $data['problem'],
                'visit_details' => TemplateForm::answers($template, FieldScope::Visit, $data['visit'] ?? []),
                'assigned_to' => $data['assigned_to'] ?? null,
                'created_by' => $user->id,
                'expected_delivery_on' => $data['expected_delivery_on'] ?? null,
            ]);

            $ticket->events()->create([
                'user_id' => $user->id,
                'type' => 'created',
                'to_status' => TicketStatus::Intake->value,
                'note' => $data['problem'],
            ]);

            return $ticket;
        });

        if ($ticket->assigned_to !== null && ($assignee = User::query()->find($ticket->assigned_to)) instanceof User) {
            TicketNotifier::assigned($ticket, $assignee, $user);
        }

        return $ticket;
    }

    /**
     * @param  array{name: string, phone: string, email?: ?string}  $input
     */
    private static function customer(array $input): VendorCustomer
    {
        $phone = VendorCustomer::normalisePhone($input['phone']);
        $customer = VendorCustomer::query()->firstOrNew(['phone' => $phone]);
        $customer->fill(['name' => $input['name'], 'email' => $input['email'] ?? $customer->email])->save();

        return $customer;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function device(ServiceTemplate $template, VendorCustomer $customer, array $data): ServiceDevice
    {
        if (! empty($data['device_id'])) {
            $device = ServiceDevice::query()->where('uuid', $data['device_id'])->firstOrFail();

            if ($device->vendor_customer_id !== $customer->id) {
                throw ValidationException::withMessages(['customer.phone' => 'This device belongs to another customer. Search by that customer\'s phone number.']);
            }

            return $device;
        }

        $details = TemplateForm::answers($template, FieldScope::Device, $data['device'] ?? []);

        return ServiceDevice::query()->create([
            'vendor_customer_id' => $customer->id,
            'service_template_id' => $template->id,
            'code' => VendorSequence::formatted('device', 'DEV'),
            'qr_token' => Str::random(40),
            'label' => self::label($template, $details),
            'serial' => isset($details['serial']) ? (string) $details['serial'] : null,
            'details' => $details,
        ]);
    }

    /**
     * A readable name for the device: its first two text answers (e.g. "Dell
     * Latitude 5420"), or the template name.
     *
     * @param  array<string, mixed>  $details
     */
    private static function label(ServiceTemplate $template, array $details): string
    {
        $parts = collect($details)->filter(fn (mixed $value, string $key): bool => is_string($value) && $key !== 'serial')->take(2)->implode(' ');

        return Str::limit($parts !== '' ? $parts : $template->name, 250);
    }
}
