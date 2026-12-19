<?php

declare(strict_types=1);

namespace App\Http\Controllers\Vendor;

use App\Enums\AccessScope;
use App\Enums\HoldReason;
use App\Enums\PhotoKind;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Enums\VendorPermission;
use App\Helpers\Toast;
use App\Http\Controllers\Controller;
use App\Http\Requests\Vendor\RecordRequest;
use App\Http\Requests\Vendor\StoreTicketRequest;
use App\Http\Requests\Vendor\TransitionRequest;
use App\Models\Approval;
use App\Models\CallbackRequest;
use App\Models\Estimate;
use App\Models\EstimateLine;
use App\Models\Handover;
use App\Models\Inspection;
use App\Models\RepairEntry;
use App\Models\ServiceDevice;
use App\Models\ServiceTemplate;
use App\Models\TemplateField;
use App\Models\TestResult;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\TicketPhoto;
use App\Models\User;
use App\Models\VendorSetting;
use App\Support\DataTable\HasDataTable;
use App\Support\Tenancy\VendorAccess;
use App\Support\Tenancy\VendorContext;
use App\Support\Tickets\DeviceQr;
use App\Support\Tickets\TemplateForm;
use App\Support\Tickets\TicketIntake;
use App\Support\Tickets\TicketRecords;
use App\Support\Tickets\TicketWorkflow;
use Illuminate\Database\Eloquent\Builder;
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
            'priorities' => TicketPriority::options(),
            'canCreate' => VendorAccess::allows($request->user(), VendorPermission::TicketsCreate),
            'tickets' => Inertia::defer(fn (): array => $this->dataTable(VendorAccess::visibleTickets(Ticket::query()->with(['customer', 'device', 'assignee']), $request->user()))
                ->allowedFilters([
                    AllowedFilter::exact('status'),
                    AllowedFilter::exact('priority'),
                    AllowedFilter::partial('number'),
                    AllowedFilter::callback('state', fn (Builder $query, mixed $value) => $this->inState($query, (array) $value)),
                ])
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
                    'priority' => $ticket->priority->value,
                    'priority_label' => $ticket->priority->label(),
                    'on_hold' => $ticket->on_hold,
                    'overdue' => $ticket->isOverdue($this->today()),
                    'assignee' => $ticket->assignee?->name,
                    'expected_delivery_on' => $ticket->expected_delivery_on?->toDateString(),
                    'created_at' => $ticket->created_at?->toIso8601String(),
                ])
                ->toArray()),
        ]);
    }

    /** Open tickets in a column per step (SRS SD-10), each with the moves this user may make. */
    public function board(Request $request): Response
    {
        $user = $request->user();
        abort_if(VendorAccess::scope($user, VendorPermission::TicketsView) === AccessScope::None, 403);

        // Capped: every card asks what blocks each of its moves.
        $tickets = VendorAccess::visibleTickets(Ticket::query()->with(['customer', 'device', 'assignee']), $user)
            ->whereNull('closed_at')->oldest('id')->limit(100)->get();
        $today = $this->today();

        return Inertia::render('vendor/tickets/board', [
            'columns' => collect(TicketStatus::cases())
                ->reject(fn (TicketStatus $status): bool => $status === TicketStatus::Cancelled)
                ->map(fn (TicketStatus $status): array => [
                    'status' => $status->value,
                    'label' => $status->label(),
                    'tickets' => $tickets->where('status', $status)->map(fn (Ticket $ticket): array => [
                        'uuid' => $ticket->uuid,
                        'number' => $ticket->number,
                        'version' => $ticket->version,
                        'customer' => $ticket->customer->name,
                        'device' => $ticket->device->label,
                        'assignee' => $ticket->assignee?->name,
                        'priority' => $ticket->priority->value,
                        'priority_label' => $ticket->priority->label(),
                        'on_hold' => $ticket->on_hold,
                        'overdue' => $ticket->isOverdue($today),
                        // A move that needs a written reason is made on the ticket itself.
                        'moves' => array_values(array_map(
                            fn (array $move): array => ['to' => $move['to']->value, 'label' => $move['label'], 'blocked_by' => $move['blocked_by']],
                            array_filter(TicketWorkflow::availableFor($ticket, $user), fn (array $move): bool => ! $move['needs_reason']),
                        )),
                    ])->values()->all(),
                ])->values()->all(),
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
            'priorities' => TicketPriority::options(),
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

        $ticket->load(['customer', 'device', 'template.fields', 'assignee', 'creator', 'events.user', 'callbacks.handler', 'inspections.author', 'estimates.author', 'estimates.lines', 'approvals.author', 'repairEntries.author', 'testResults.author', 'handovers.author', 'photos']);

        return Inertia::render('vendor/tickets/show', [
            'ticket' => [
                'uuid' => $ticket->uuid,
                'number' => $ticket->number,
                'status' => $ticket->status->value,
                'status_label' => $ticket->status->label(),
                'version' => $ticket->version,
                'priority' => $ticket->priority->label(),
                'overdue' => $ticket->isOverdue($this->today()),
                'is_open' => $ticket->isOpen(),
                'on_hold' => $ticket->on_hold,
                'hold_reason' => $ticket->hold_reason?->label(),
                'hold_note' => $ticket->hold_note,
                'hold_since' => $ticket->hold_since?->toIso8601String(),
                'resolution' => $ticket->resolution?->label(),
                'problem' => $ticket->problem,
                'template' => $ticket->template->name,
                'estimated_cost' => $ticket->estimated_cost,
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
            'records' => $this->records($ticket),
            'photos' => $ticket->photos->map(fn (TicketPhoto $photo): array => [
                'uuid' => $photo->uuid,
                'kind' => $photo->kind->label(),
                'url' => route('vendor.tickets.photos.show', [$ticket, $photo]),
            ]),
            'photoKinds' => PhotoKind::options(),
            'moves' => array_map(fn (array $move): array => [...$move, 'to' => $move['to']->value], TicketWorkflow::availableFor($ticket, $user)),
            'forms' => $this->openForms($ticket, $user),
            'holdReasons' => HoldReason::options(),
            'taxPercent' => (string) VendorSetting::current()->tax_percent,
            'can' => [
                'assign' => VendorAccess::allows($user, VendorPermission::TicketsAssign, $ticket),
                'note' => VendorAccess::allows($user, VendorPermission::TicketsUpdate, $ticket),
                'removePhotos' => VendorAccess::allows($user, VendorPermission::TicketsCreate, $ticket),
                'hold' => ! $ticket->on_hold && $ticket->isOpen() && $ticket->status->allowsHold() && VendorAccess::allows($user, VendorPermission::TicketsUpdate, $ticket),
                'release' => $ticket->on_hold && VendorAccess::allows($user, VendorPermission::TicketsUpdate, $ticket),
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

        // Back to whichever page asked: the ticket or the board.
        return back();
    }

    /** One stage record; TicketRecords checks the step and the permission. */
    public function record(RecordRequest $request, Ticket $ticket, string $type): RedirectResponse
    {
        $user = $request->user();
        VendorAccess::authorize($user, VendorPermission::TicketsView, $ticket);
        $data = $request->validated();

        match ($type) {
            'inspection' => TicketRecords::inspect($ticket, $data['findings'], $user),
            'estimate' => TicketRecords::estimate($ticket, array_values($data['lines']), $data['notes'] ?? null, $user),
            'approval' => TicketRecords::approve($ticket, $data['decision'], $data['decided_by_name'], $data['channel'], $data['reason'] ?? null, $user),
            'repair' => TicketRecords::repair($ticket, $data['notes'], $user),
            'test' => TicketRecords::test($ticket, $data['outcome'], $data['notes'] ?? null, $user),
            default => TicketRecords::handover($ticket, $data['collected_by_name'], isset($data['amount_collected']) ? (string) $data['amount_collected'] : null, $data['notes'] ?? null, $user),
        };

        Toast::success('Saved.');

        return to_route('vendor.tickets.show', $ticket);
    }

    public function hold(Request $request, Ticket $ticket): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', Rule::enum(HoldReason::class)],
            'note' => ['nullable', 'string', 'max:500'],
            'version' => ['nullable', 'integer'],
        ]);

        TicketWorkflow::hold($ticket, HoldReason::from($data['reason']), $data['note'] ?? null, $request->user(), isset($data['version']) ? (int) $data['version'] : null);

        return back();
    }

    public function release(Request $request, Ticket $ticket): RedirectResponse
    {
        TicketWorkflow::release($ticket, $request->user());

        return back();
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
     * Any of the chosen states matches.
     *
     * @param  Builder<\Illuminate\Database\Eloquent\Model>  $query
     * @param  array<int|string, mixed>  $states
     */
    private function inState(Builder $query, array $states): void
    {
        $query->where(function (Builder $query) use ($states): void {
            foreach ($states as $state) {
                $query->orWhere(function (Builder $query) use ($state): void {
                    match ($state) {
                        'open' => $query->whereNull('closed_at'),
                        'overdue' => $query->whereNull('closed_at')->whereNotNull('expected_delivery_on')->where('expected_delivery_on', '<', $this->today()),
                        'on_hold' => $query->where('on_hold', true),
                        'unassigned' => $query->whereNull('closed_at')->whereNull('assigned_to'),
                        default => $query->whereRaw('1 = 0'),
                    };
                });
            }
        });
    }

    /** Today's date where the shop is. */
    private function today(): string
    {
        return now(app(VendorContext::class)->vendor()?->timezone)->toDateString();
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
     * @return array<string, mixed>
     */
    private function records(Ticket $ticket): array
    {
        $by = fn (Inspection|Estimate|Approval|RepairEntry|TestResult|Handover $record): array => [
            'id' => $record->id,
            'by' => $record->author?->name,
            'at' => $record->created_at?->toIso8601String(),
        ];
        $estimate = $ticket->estimates->first();
        $approval = $estimate instanceof Estimate ? $ticket->approvals->firstWhere('estimate_id', $estimate->id) : null;
        $handover = $ticket->handovers->first();

        return [
            'inspections' => $ticket->inspections->map(fn (Inspection $record): array => [...$by($record), 'findings' => $record->findings])->all(),
            'estimate' => $estimate instanceof Estimate ? [
                ...$by($estimate),
                'subtotal' => $estimate->subtotal,
                'tax_percent' => $estimate->tax_percent,
                'tax_amount' => $estimate->tax_amount,
                'total' => $estimate->total,
                'notes' => $estimate->notes,
                'lines' => $estimate->lines->map(fn (EstimateLine $line): array => [
                    'id' => $line->id,
                    'kind' => $line->kind,
                    'description' => $line->description,
                    'quantity' => $line->quantity,
                    'unit_price' => $line->unit_price,
                    'line_total' => $line->line_total,
                ])->all(),
            ] : null,
            'approval' => $approval instanceof Approval ? [
                ...$by($approval),
                'decision' => $approval->decision,
                'decided_by_name' => $approval->decided_by_name,
                'channel' => $approval->channel,
                'reason' => $approval->reason,
            ] : null,
            'repairs' => $ticket->repairEntries->map(fn (RepairEntry $record): array => [...$by($record), 'notes' => $record->notes])->all(),
            'tests' => $ticket->testResults->map(fn (TestResult $record): array => [...$by($record), 'outcome' => $record->outcome, 'notes' => $record->notes])->all(),
            'handover' => $handover instanceof Handover ? [
                ...$by($handover),
                'collected_by_name' => $handover->collected_by_name,
                'amount_collected' => $handover->amount_collected,
                'notes' => $handover->notes,
            ] : null,
        ];
    }

    /**
     * The records this user may add at the ticket's current step.
     *
     * @return list<string>
     */
    private function openForms(Ticket $ticket, User $user): array
    {
        if (! $ticket->isOpen()) {
            return [];
        }

        $forms = match ($ticket->status) {
            TicketStatus::Inspection => ['inspection' => VendorPermission::InspectionRecord],
            TicketStatus::Estimate => ['estimate' => VendorPermission::EstimateCreate],
            TicketStatus::Approval => ['approval' => VendorPermission::ApprovalRecord, 'estimate' => VendorPermission::EstimateCreate],
            TicketStatus::Repair => ['repair' => VendorPermission::RepairRecord],
            TicketStatus::Testing => ['test' => VendorPermission::TestRecord],
            TicketStatus::Handover => ['handover' => VendorPermission::HandoverRecord],
            default => [],
        };

        return array_keys(array_filter($forms, fn (VendorPermission $permission): bool => VendorAccess::allows($user, $permission, $ticket)));
    }
}
