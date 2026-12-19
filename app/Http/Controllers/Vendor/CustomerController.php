<?php

declare(strict_types=1);

namespace App\Http\Controllers\Vendor;

use App\Enums\VendorPermission;
use App\Http\Controllers\Controller;
use App\Models\ServiceDevice;
use App\Models\Ticket;
use App\Models\VendorCustomer;
use App\Models\VendorSetting;
use App\Support\DataTable\HasDataTable;
use App\Support\Tenancy\VendorAccess;
use App\Support\Tickets\DeviceQr;
use App\Support\Tickets\TemplateForm;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\QueryBuilder\AllowedFilter;

/** Customers and their devices (SRS FR-CU). */
final class CustomerController extends Controller
{
    use HasDataTable;

    public function index(Request $request): Response
    {
        VendorAccess::authorize($request->user(), VendorPermission::Customers);

        return Inertia::render('vendor/customers/index', [
            'customers' => Inertia::defer(fn (): array => $this->dataTable(VendorCustomer::query()->withCount(['devices', 'tickets']))
                ->allowedFilters([AllowedFilter::partial('name'), AllowedFilter::partial('phone')])
                ->globalSearch(['name', 'phone', 'email'])
                ->allowedSorts(['name', 'created_at'])
                ->defaultSort('-created_at')
                ->transform(fn (VendorCustomer $customer): array => [
                    'uuid' => $customer->uuid,
                    'name' => $customer->name,
                    'phone' => $customer->phone,
                    'email' => $customer->email,
                    'devices_count' => $customer->devices_count,
                    'tickets_count' => $customer->tickets_count,
                ])
                ->toArray()),
        ]);
    }

    public function show(Request $request, VendorCustomer $customer): Response
    {
        VendorAccess::authorize($request->user(), VendorPermission::Customers);

        $customer->load(['devices' => fn ($query) => $query->withCount('tickets')->latest('id')]);

        return Inertia::render('vendor/customers/show', [
            'customer' => $customer->only(['uuid', 'name', 'phone', 'email']),
            'devices' => $customer->devices->map(fn (ServiceDevice $device): array => [
                'uuid' => $device->uuid,
                'code' => $device->code,
                'label' => $device->label,
                'serial' => $device->serial,
                'tickets_count' => $device->tickets_count,
            ]),
        ]);
    }

    /** Intake lookup: who is this phone number, and which of their devices do we know? */
    public function lookup(Request $request): JsonResponse
    {
        abort_unless(VendorAccess::allows($request->user(), VendorPermission::TicketsCreate), 403);

        $phone = VendorCustomer::normalisePhone((string) $request->query('phone', ''));
        $customer = mb_strlen($phone) >= 6 ? VendorCustomer::query()->with('devices')->where('phone', $phone)->first() : null;

        return response()->json($customer === null ? ['customer' => null] : [
            'customer' => [
                'name' => $customer->name,
                'phone' => $customer->phone,
                'email' => $customer->email,
                'devices' => $customer->devices->map(fn (ServiceDevice $device): array => [
                    'uuid' => $device->uuid,
                    'label' => "{$device->code} · {$device->label}",
                    'template' => $device->template?->uuid,
                ]),
            ],
        ]);
    }

    /** A device and its full service history, newest visit first. */
    public function device(Request $request, ServiceDevice $device): Response
    {
        $user = $request->user();
        VendorAccess::authorize($user, VendorPermission::Customers);

        $device->load(['customer', 'template.fields']);
        $tickets = VendorAccess::visibleTickets($device->tickets()->getQuery(), $user)->with('assignee')->latest('id')->get();

        return Inertia::render('vendor/devices/show', [
            'device' => [
                'uuid' => $device->uuid,
                'code' => $device->code,
                'label' => $device->label,
                'serial' => $device->serial,
                'details' => $device->template ? TemplateForm::display($device->template, $device->details) : [],
                'customer' => $device->customer->only(['uuid', 'name', 'phone']),
                'qr' => DeviceQr::present($device),
            ],
            'tickets' => $tickets->map(fn (Ticket $ticket): array => [
                'uuid' => $ticket->uuid,
                'number' => $ticket->number,
                'status' => $ticket->status->value,
                'status_label' => $ticket->status->label(),
                'problem' => $ticket->problem,
                'final_amount' => $ticket->final_amount,
                'assignee' => $ticket->assignee?->name,
                'created_at' => $ticket->created_at?->toIso8601String(),
                'closed_at' => $ticket->closed_at?->toIso8601String(),
            ]),
            'canCreate' => VendorAccess::allows($user, VendorPermission::TicketsCreate),
        ]);
    }

    /** The printable QR sticker for the device. */
    public function sticker(Request $request, ServiceDevice $device): Response
    {
        $user = $request->user();
        abort_unless(VendorAccess::allows($user, VendorPermission::Customers) || VendorAccess::allows($user, VendorPermission::TicketsCreate), 403);

        $settings = VendorSetting::current();

        return Inertia::render('print/device-sticker', [
            'device' => ['uuid' => $device->uuid, 'code' => $device->code, 'label' => $device->label, 'qr' => DeviceQr::present($device)],
            'shop' => ['name' => $settings->display_name ?: $device->vendor->name, 'phone' => $settings->phone],
        ]);
    }
}
