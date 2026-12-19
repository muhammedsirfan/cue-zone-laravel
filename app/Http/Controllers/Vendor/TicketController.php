<?php

declare(strict_types=1);

namespace App\Http\Controllers\Vendor;

use App\Enums\AccessScope;
use App\Enums\TicketStatus;
use App\Enums\VendorPermission;
use App\Helpers\Toast;
use App\Http\Controllers\Controller;
use App\Http\Requests\Vendor\StoreTicketRequest;
use App\Http\Requests\Vendor\TransitionRequest;
use App\Models\CallbackRequest;
use App\Models\ServiceDevice;
use App\Models\ServiceTemplate;
use App\Models\TemplateField;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\User;
use App\Models\VendorSetting;
use App\Support\DataTable\HasDataTable;
use App\Support\Tenancy\VendorAccess;
use App\Support\Tenancy\VendorContext;
use App\Support\Tickets\DeviceQr;
use App\Support\Tickets\TemplateForm;
use App\Support\Tickets\TicketIntake;
use App\Support\Tickets\TicketWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\QueryBuilder\AllowedFilter;

/** Tickets (SRS FR-TK): list, raise, view, move through the workflow. */
final class TicketController extends Controller
{
    use HasDataTable;

    public function index(Request $request): Response
    {
        abort_if(VendorAccess::scope($request->user(), VendorPermission::TicketsView) === AccessScope::None, 403);

        return Inertia::render('vendor/tickets/index', [
            'statuses' => TicketStatus::options(),
            'canCreate' => VendorAccess::allows($request->user(), VendorPermission::TicketsCreate),
            'tickets' => Inertia::defer(fn (): array => $this->dataTable(VendorAccess::visibleTickets(Ticket::query()->with(['customer', 'device', 'assignee']), $request->user()))
                ->allowedFilters([AllowedFilter::exact('status'), AllowedFilter::partial('number')])
                ->globalSearch(['number', 'problem'])
                ->allowedSorts(['number', 'created_at', 'expected_delivery_on'])
                ->defaultSort('-created_at')
                ->transform(fn (Ticket $ticket): array => [
                    'uuid' => $ticket->uuid,
                    'number' => $ticket->number,
                    'customer' => $ticket->customer->name,
                    'phone' => $ticket->customer->phone,
                    'device' => $ticket->device->label,
                    'status' => $ticket->status->value,
                    'status_label' => $ticket->status->label(),
                    'assignee' => $ticket->assignee?->name,
                    'expected_delivery_on' => $ticket->expected_delivery_on?->toDateString(),
                    'created_at' => $ticket->created_at?->toIso8601String(),
                ])
                ->toArray()),
        ]);
    }

    public function create(Request $request, VendorContext $context): Response
    {
        VendorAccess::authorize($request->user(), VendorPermission::TicketsCreate);

        $device = $request->filled('device')
            ? ServiceDevice::query()->with('customer')->where('uuid', $request->string('device'))->first()
            : null;

        $templateUuid = $request->string('template')->value() ?: $device?->template?->uuid;
        $template = $templateUuid ? ServiceTemplate::query()->active()->with('fields')->where('uuid', $templateUuid)->first() : null;

        return Inertia::render('vendor/tickets/create', [
            'templates' => ServiceTemplate::query()->active()->orderBy('name')->get()->map(fn (ServiceTemplate $item): array => ['label' => $item->name, 'value' => $item->uuid]),
            'template' => $template === null ? null : [
                'uuid' => $template->uuid,
                'name' => $template->name,
                'fields' => $template->fields->map(fn (TemplateField $field): array => $field->toSchema()),
            ],
            'device' => $device === null ? null : [
                'uuid' => $device->uuid,
                'code' => $device->code,
                'label' => $device->label,
                'customer' => ['name' => $device->customer->name, 'phone' => $device->customer->phone, 'email' => $device->customer->email],
                'open_ticket' => $device->openTicket()?->number,
            ],
            'staff' => $this->staffOptions($context),
            'canOverride' => VendorAccess::isVendorAdmin($request->user()),
        ]);
    }

    public function store(StoreTicketRequest $request): RedirectResponse
    {
        $template = $request->template();
        abort_if(! $template instanceof ServiceTemplate, 422);

        $data = $request->validated();
        $ticket = TicketIntake::raise($template, [
            ...$data,
            'assigned_to' => filled($data['assigned_to'] ?? null) ? User::query()->where('uuid', $data['assigned_to'])->value('id') : null,
        ], $request->user());

        Toast::success("Ticket {$ticket->number} raised.");

        return to_route('vendor.tickets.show', $ticket);
    }

    public function show(Request $request, Ticket $ticket, VendorContext $context): Response
    {
        $user = $request->user();
        VendorAccess::authorize($user, VendorPermission::TicketsView, $ticket);

        $ticket->load(['customer', 'device', 'template.fields', 'assignee', 'creator', 'events.user', 'callbacks.handler']);

        return Inertia::render('vendor/tickets/show', [
            'ticket' => [
                'uuid' => $ticket->uuid,
                'number' => $ticket->number,
                'status' => $ticket->status->value,
                'status_label' => $ticket->status->label(),
                'held_from' => $ticket->held_from?->label(),
                'problem' => $ticket->problem,
                'template' => $ticket->template->name,
                'diagnosis' => $ticket->diagnosis,
                'estimated_cost' => $ticket->estimated_cost,
                'decision' => $ticket->decision,
                'final_amount' => $ticket->final_amount,
                'expected_delivery_on' => $ticket->expected_delivery_on?->toDateString(),
                'created_at' => $ticket->created_at?->toIso8601String(),
                'created_by' => $ticket->creator?->name,
                'assignee' => $ticket->assignee?->name,
                'assigned_to' => $ticket->assignee?->uuid,
                'visit_details' => TemplateForm::display($ticket->template, $ticket->visit_details),
                'customer' => ['uuid' => $ticket->customer->uuid, 'name' => $ticket->customer->name, 'phone' => $ticket->customer->phone, 'email' => $ticket->customer->email],
                'device' => [
                    'uuid' => $ticket->device->uuid,
                    'code' => $ticket->device->code,
                    'label' => $ticket->device->label,
                    'details' => TemplateForm::display($ticket->template, $ticket->device->details),
                    'qr' => DeviceQr::present($ticket->device),
                ],
                'currency' => $context->vendor()?->currency,
            ],
            'timeline' => $ticket->events->map(fn (TicketEvent $event): array => [
                'id' => $event->id,
                'type' => $event->type,
                'from' => $event->from_status ? TicketStatus::from($event->from_status)->label() : null,
                'to' => $event->to_status ? TicketStatus::from($event->to_status)->label() : null,
                'note' => $event->note,
                'is_public' => $event->is_public,
                'data' => $event->data,
                'user' => $event->user?->name,
                'at' => $event->created_at?->toIso8601String(),
            ]),
            'callbacks' => $ticket->callbacks->map(fn (CallbackRequest $callback): array => [
                'uuid' => $callback->uuid,
                'note' => $callback->note,
                'open' => $callback->isOpen(),
                'handled_by' => $callback->handler?->name,
                'handled_at' => $callback->handled_at?->toIso8601String(),
                'at' => $callback->created_at?->toIso8601String(),
            ]),
            'nextStatuses' => $this->statusOptions($ticket, TicketWorkflow::nextFor($ticket, $user)),
            'can' => [
                'assign' => VendorAccess::allows($user, VendorPermission::TicketsAssign, $ticket),
                'note' => VendorAccess::allows($user, VendorPermission::TicketsUpdate, $ticket),
            ],
            'staff' => $this->staffOptions($context),
        ]);
    }

    /** The check-in receipt handed to the customer, with the device's QR. */
    public function jobCard(Request $request, Ticket $ticket, VendorContext $context): Response
    {
        VendorAccess::authorize($request->user(), VendorPermission::TicketsView, $ticket);

        $ticket->load(['customer', 'device', 'template.fields', 'creator']);
        $settings = VendorSetting::current();
        $vendor = $context->vendor();

        return Inertia::render('print/job-card', [
            'ticket' => [
                'uuid' => $ticket->uuid,
                'number' => $ticket->number,
                'problem' => $ticket->problem,
                'created_at' => $ticket->created_at?->toIso8601String(),
                'created_by' => $ticket->creator?->name,
                'expected_delivery_on' => $ticket->expected_delivery_on?->toDateString(),
                // The customer keeps this sheet, so a device password or PIN never goes on it.
                'visit_details' => array_values(array_filter(
                    TemplateForm::display($ticket->template, $ticket->visit_details),
                    fn (array $row): bool => preg_match('/password|passcode|\bpin\b/i', $row['label']) !== 1,
                )),
                'customer' => ['name' => $ticket->customer->name, 'phone' => $ticket->customer->phone],
                'device' => [
                    'code' => $ticket->device->code,
                    'label' => $ticket->device->label,
                    'serial' => $ticket->device->serial,
                    'details' => TemplateForm::display($ticket->template, $ticket->device->details),
                    'qr' => DeviceQr::present($ticket->device),
                ],
            ],
            'shop' => [
                'name' => $settings->display_name ?: $vendor?->name,
                'phone' => $settings->phone ?: $vendor?->phone,
                'email' => $settings->email ?: $vendor?->email,
                'address' => $settings->address ?: $vendor?->address,
                'tax_number' => $settings->tax_number,
                'logo' => $settings->logoUrl(),
                'terms' => $settings->ticket_terms,
            ],
        ]);
    }

    public function transition(TransitionRequest $request, Ticket $ticket): RedirectResponse
    {
        VendorAccess::authorize($request->user(), VendorPermission::TicketsView, $ticket);
        $data = $request->validated();
        TicketWorkflow::move($ticket, TicketStatus::from($data['status']), $request->user(), $data);

        Toast::success("Ticket {$ticket->number} is now {$ticket->status->label()}.");

        return to_route('vendor.tickets.show', $ticket);
    }

    public function assign(Request $request, Ticket $ticket, VendorContext $context): RedirectResponse
    {
        VendorAccess::authorize($request->user(), VendorPermission::TicketsAssign, $ticket);
        $data = $request->validate(['assigned_to' => ['nullable', 'string', Rule::exists('users', 'uuid')->where('vendor_id', $context->id())]]);

        TicketWorkflow::assign($ticket, filled($data['assigned_to'] ?? null) ? User::query()->where('uuid', $data['assigned_to'])->first() : null, $request->user());

        Toast::success('Assignment saved.');

        return back();
    }

    public function note(Request $request, Ticket $ticket): RedirectResponse
    {
        VendorAccess::authorize($request->user(), VendorPermission::TicketsUpdate, $ticket);
        $data = $request->validate(['note' => ['required', 'string', 'max:2000'], 'is_public' => ['sometimes', 'boolean']]);

        TicketWorkflow::note($ticket, $data['note'], $request->user(), (bool) ($data['is_public'] ?? false));

        return back();
    }

    /**
     * @return list<array{label: string, value: string}>
     */
    private function staffOptions(VendorContext $context): array
    {
        return User::query()->where('vendor_id', $context->id())->where('status', 1)->orderBy('name')->get()
            ->map(fn (User $user): array => ['label' => $user->name, 'value' => $user->uuid])->values()->all();
    }

    /**
     * The current status first, so the form opens on it, then every status it can move to.
     *
     * @param  list<TicketStatus>  $targets
     * @return list<array{label: string, value: string, needs_reason: bool}>
     */
    private function statusOptions(Ticket $ticket, array $targets): array
    {
        if ($targets === []) {
            return [];
        }

        return [
            ['label' => "{$ticket->status->label()} (current)", 'value' => $ticket->status->value, 'needs_reason' => false],
            ...array_map(fn (TicketStatus $status): array => [
                'label' => $status->label(),
                'value' => $status->value,
                'needs_reason' => in_array($status, [TicketStatus::OnHold, TicketStatus::Cancelled], true) || $ticket->status->isCorrectionTo($status),
            ], $targets),
        ];
    }
}
