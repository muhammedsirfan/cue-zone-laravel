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
use App\Models\Booking;
use Illuminate\Support\Facades\DB;
use App\Models\Approval;
use App\Models\CallbackRequest;
use App\Models\CustomField;
use App\Models\Estimate;
use App\Models\EstimateLine;
use App\Models\Handover;
use App\Models\Inspection;
use App\Models\RepairEntry;
use App\Models\ServiceType;
use App\Models\TestResult;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\TicketItem;
use App\Models\TicketPhoto;
use App\Models\User;
use App\Models\VendorCustomer;
use App\Models\VendorSetting;
use App\Support\DataTable\HasDataTable;
use App\Support\Tenancy\VendorAccess;
use App\Support\Tenancy\VendorContext;
use App\Support\Tickets\CustomFields;
use App\Support\Tickets\TicketIntake;
use App\Support\Tickets\TicketItems;
use App\Support\Tickets\TicketLinks;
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

    /**
     * @return list<array{label: string, value: string}>
     */
    public static function languages(): array
    {
        return [['label' => 'English', 'value' => 'en'], ['label' => 'Arabic', 'value' => 'ar'], ['label' => 'Hindi', 'value' => 'hi']];
    }

    public function index(Request $request): Response
    {
        abort_if(VendorAccess::scope($request->user(), VendorPermission::TicketsView) === AccessScope::None, 403);

        return Inertia::render('vendor/tickets/index', [
            'statuses' => TicketStatus::options(),
            'priorities' => TicketPriority::options(),
            'canCreate' => VendorAccess::allows($request->user(), VendorPermission::TicketsCreate),
            'tickets' => Inertia::defer(fn (): array => $this->dataTable(VendorAccess::visibleTickets(Ticket::query()->with(['customer', 'assignee']), $request->user()))
                ->allowedFilters([
                    AllowedFilter::exact('status'),
                    AllowedFilter::exact('priority'),
                    AllowedFilter::partial('number'),
                    AllowedFilter::callback('state', fn (Builder $query, mixed $value) => $this->inState($query, (array) $value)),
                    // The search box: number, problem, item, identifier, or the customer's phone ending.
                    AllowedFilter::callback('search', fn (Builder $query, mixed $value) => $this->search($query, (string) $value))->delimiter(''),
                ])
                ->allowedSorts(['number', 'created_at', 'expected_delivery_on'])
                ->defaultSort('-created_at')
                ->transform(fn (Ticket $ticket): array => [
                    'uuid' => $ticket->uuid,
                    'number' => $ticket->number,
                    'customer' => $ticket->customer->name,
                    'phone' => $ticket->customer->phone,
                    'item' => $ticket->item_summary,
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
        $tickets = VendorAccess::visibleTickets(Ticket::query()->with(['customer', 'assignee']), $user)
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
                        'item' => $ticket->item_summary,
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

        $types = ServiceType::query()->active()->orderBy('name')->get();
        $type = $types->firstWhere('uuid', $request->string('type')->value()) ?? ($types->count() === 1 ? $types->first() : null);
        $customer = $request->filled('customer') ? VendorCustomer::query()->where('uuid', $request->string('customer'))->first() : null;

        $booking = null;
        if ($request->filled('booking')) {
            VendorAccess::authorize($request->user(), VendorPermission::Bookings);
            $booking = Booking::query()->where('uuid', $request->query('booking'))->where('status', 'new')->firstOrFail();
        }

        return Inertia::render('vendor/tickets/create', [
            'booking' => $booking?->only(['uuid', 'name', 'phone', 'email', 'problem', 'address']),
            'serviceTypes' => $types->map(fn (ServiceType $item): array => ['label' => $item->name, 'value' => $item->uuid])->values(),
            'serviceType' => $type instanceof ServiceType ? [
                'uuid' => $type->uuid,
                'name' => $type->name,
                'item_identifier_label' => $type->item_identifier_label,
                'fields' => $type->activeFields()->map(fn (CustomField $field): array => $field->toSchema())->values(),
            ] : null,
            'customer' => $customer instanceof VendorCustomer ? $this->customerPayload($customer) : null,
            'staff' => $this->staffOptions($context),
            'priorities' => TicketPriority::options(),
            'languages' => self::languages(),
            'maxItems' => TicketItems::MAX,
            'today' => $this->today(),
        ]);
    }

    public function store(StoreTicketRequest $request): RedirectResponse
    {
        $type = $request->serviceType();
        abort_if(! $type instanceof ServiceType, 422);

        $data = $request->validated();
        $payload = [
            ...$data,
            'items' => array_values($data['items']),
            'assigned_to' => filled($data['assigned_to'] ?? null) ? User::query()->where('uuid', $data['assigned_to'])->value('id') : null,
        ];
        $ticket = DB::transaction(function () use ($request, $type, $payload): Ticket {
            $booking = null;
            if ($request->filled('booking')) {
                VendorAccess::authorize($request->user(), VendorPermission::Bookings);
                $booking = Booking::query()->where('uuid', $request->query('booking'))
                    ->where('status', 'new')->lockForUpdate()->firstOrFail();
            }
            $ticket = TicketIntake::raise($type, $payload, $request->user());
            $booking?->handleOnce($request->user(), $ticket);

            return $ticket;
        });

        Toast::success("Ticket {$ticket->number} raised.");

        return to_route('vendor.tickets.show', $ticket)->with('print_labels', $ticket->uuid);
    }

    /** Add an item, until the repair starts. */
    public function storeItem(Request $request, Ticket $ticket): RedirectResponse
    {
        $data = $request->validate([...TicketItems::rules('item'), 'version' => ['nullable', 'integer']]);
        TicketItems::add($ticket, $data['item'], $request->user(), isset($data['version']) ? (int) $data['version'] : null);

        return back();
    }

    public function updateItem(Request $request, Ticket $ticket, string $item): RedirectResponse
    {
        $data = $request->validate([...TicketItems::rules('item'), 'version' => ['nullable', 'integer']]);
        TicketItems::update($ticket, $this->item($ticket, $item), $data['item'], $request->user(), isset($data['version']) ? (int) $data['version'] : null);

        return back();
    }

    public function destroyItem(Request $request, Ticket $ticket, string $item): RedirectResponse
    {
        $version = $request->integer('version') ?: null;
        TicketItems::remove($ticket, $this->item($ticket, $item), $request->user(), $version);

        return back();
    }

    /** New answers to the custom fields, while items may still change. */
    public function updateFields(Request $request, Ticket $ticket): RedirectResponse
    {
        VendorAccess::authorize($request->user(), VendorPermission::TicketsUpdate, $ticket);
        abort_unless(TicketItems::canEdit($ticket), 422, 'This ticket can no longer change.');

        $data = $request->validate([...CustomFields::rules($ticket->serviceType), 'custom_fields' => ['nullable', 'array'], 'version' => ['nullable', 'integer']]);

        \Illuminate\Support\Facades\DB::transaction(function () use ($ticket, $data): void {
            TicketWorkflow::lock($ticket);
            TicketWorkflow::refuseStale($ticket, isset($data['version']) ? (int) $data['version'] : null);
            $ticket->forceFill(['custom_fields' => CustomFields::answers($ticket->serviceType, $data['custom_fields'] ?? []), 'version' => $ticket->version + 1])->save();
        });

        Toast::success('Saved.');

        return back();
    }

    public function show(Request $request, Ticket $ticket, VendorContext $context): Response
    {
        $user = $request->user();
        VendorAccess::authorize($user, VendorPermission::TicketsView, $ticket);

        $ticket->load(['customer', 'serviceType', 'items', 'assignee', 'creator', 'events.user', 'callbacks.handler', 'inspections.author', 'estimates.author', 'estimates.lines', 'approvals.author', 'repairEntries.author', 'testResults.author', 'handovers.author', 'photos']);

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
                'service_type' => $ticket->serviceType->name,
                'item_identifier_label' => $ticket->serviceType->item_identifier_label,
                'estimated_cost' => $ticket->estimated_cost,
                'final_amount' => $ticket->final_amount,
                'expected_delivery_on' => $ticket->expected_delivery_on?->toDateString(),
                'created_at' => $ticket->created_at?->toIso8601String(),
                'created_by' => $ticket->creator?->name,
                'assignee' => $ticket->assignee?->name,
                'assigned_to' => $ticket->assignee?->uuid,
                'custom_fields' => CustomFields::display($ticket->serviceType, $ticket->custom_fields),
                'custom_values' => $ticket->custom_fields ?? (object) [],
                'customer' => ['uuid' => $ticket->customer->uuid, 'name' => $ticket->customer->name, 'phone' => $ticket->customer->phone, 'email' => $ticket->customer->email],
                'items' => $ticket->items->map(fn (TicketItem $item): array => $item->toPayload())->values(),
                'tracking_url' => $ticket->tracking_revoked_at || ! VendorSetting::current()->tracking_enabled ? null : TicketLinks::trackingUrl($ticket),
                'resend_url' => $ticket->customer->email && VendorAccess::allows($request->user(), VendorPermission::TicketsUpdate, $ticket) ? route('vendor.tickets.resend', $ticket) : null,
                'links_url' => VendorAccess::allows($request->user(), VendorPermission::TicketsUpdate, $ticket) ? route('vendor.tickets.links', $ticket) : null,
                'label_enabled' => ! $ticket->scan_revoked_at,
                'currency' => $context->vendor()?->currency,
            ],
            'timeline' => $ticket->events->map(fn (TicketEvent $event): array => [
                'id' => $event->id,
                'type' => $event->type,
                'from' => $event->from_status ? TicketStatus::from($event->from_status)->label() : null,
                'to' => $event->to_status ? TicketStatus::from($event->to_status)->label() : null,
                'note' => $event->note,
                'is_public' => $event->is_public,
                'correction_url' => $event->type === 'note' && $event->user_id === $request->user()->id
                    && VendorAccess::allows($request->user(), VendorPermission::TicketsUpdate, $ticket)
                    ? route('vendor.tickets.correct', [$ticket, $event->id]) : null,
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
            'chatUrl' => VendorSetting::current()->chat_enabled ? route('vendor.tickets.chat', $ticket) : null,
            'promptLabels' => $request->session()->get('print_labels') === $ticket->uuid,
            'invoiceUrl' => route('vendor.tickets.invoices.index', $ticket),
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
            'fields' => $ticket->serviceType->activeFields()->map(fn (CustomField $field): array => $field->toSchema())->values(),
            'taxPercent' => (string) VendorSetting::current()->tax_percent,
            'can' => [
                'assign' => VendorAccess::allows($user, VendorPermission::TicketsAssign, $ticket),
                'note' => VendorAccess::allows($user, VendorPermission::TicketsUpdate, $ticket),
                'removePhotos' => VendorAccess::allows($user, VendorPermission::TicketsCreate, $ticket),
                'editItems' => TicketItems::canEdit($ticket) && VendorAccess::allows($user, VendorPermission::TicketsUpdate, $ticket),
                'removeItems' => TicketItems::canRemove($ticket) && VendorAccess::allows($user, VendorPermission::TicketsUpdate, $ticket),
                'hold' => ! $ticket->on_hold && $ticket->isOpen() && $ticket->status->allowsHold() && VendorAccess::allows($user, VendorPermission::TicketsUpdate, $ticket),
                'release' => $ticket->on_hold && VendorAccess::allows($user, VendorPermission::TicketsUpdate, $ticket),
            ],
            'staff' => $this->staffOptions($context),
        ]);
    }

    /** The check-in receipt handed to the customer, with their tracking link's QR. */
    public function receipt(Request $request, Ticket $ticket, VendorContext $context): Response
    {
        VendorAccess::authorize($request->user(), VendorPermission::TicketsView, $ticket);

        $ticket->load(['customer', 'serviceType', 'items', 'creator']);

        $document = $request->query('document', 'receipt');
        abort_unless(in_array($document, ['receipt', 'estimate', 'handover'], true), 404);

        $estimate = $document === 'estimate' ? $ticket->currentEstimate() : null;
        $handover = $document === 'handover' ? $ticket->handovers()->first() : null;
        abort_if($document === 'estimate' && ! $estimate, 404);
        abort_if($document === 'handover' && ! $handover, 404);

        return Inertia::render('print/receipt', [
            'currency' => $context->vendor()?->currency,
            'estimate' => $estimate ? [
                ...$estimate->only(['subtotal', 'tax_percent', 'tax_amount', 'total', 'created_at']),
                'lines' => $estimate->lines->map(fn (EstimateLine $line): array => $line->only([
                    'id', 'description', 'quantity', 'unit_price', 'line_total',
                ]))->values(),
            ] : null,
            'handover' => $handover?->only(['collected_by_name', 'amount_collected', 'created_at']),
            'ticket' => [
                'uuid' => $ticket->uuid,
                'number' => $ticket->number,
                'service_type' => $ticket->serviceType->name,
                'item_identifier_label' => $ticket->serviceType->item_identifier_label,
                'created_at' => $ticket->created_at?->toIso8601String(),
                'created_by' => $ticket->creator?->name,
                'expected_delivery_on' => $ticket->expected_delivery_on?->toDateString(),
                // The customer keeps this sheet, so a device password or PIN never goes on it.
                'custom_fields' => array_values(array_filter(
                    CustomFields::display($ticket->serviceType, $ticket->custom_fields, publicOnly: true),
                    fn (array $row): bool => preg_match('/password|passcode|\bpin\b/i', $row['label']) !== 1,
                )),
                'customer' => ['name' => $ticket->customer->name, 'phone' => $ticket->customer->phone],
                'items' => $ticket->items->map(fn (TicketItem $item): array => $item->toPayload())->values(),
                'signature' => $document === 'receipt' ? $ticket->intake_signature : null,
                'qr' => $ticket->tracking_revoked_at || ! VendorSetting::current()->tracking_enabled ? null : TicketLinks::present($ticket, TicketLinks::TRACK),
            ],
            'shop' => $this->shop($context),
        ]);
    }

    /** The label stuck on the item: its QR opens the ticket for the shop's staff only. */
    public function label(Request $request, Ticket $ticket, VendorContext $context): Response
    {
        VendorAccess::authorize($request->user(), VendorPermission::TicketsView, $ticket);

        abort_if($ticket->scan_revoked_at !== null, 404);
        $ticket->load(['customer', 'items']);

        return Inertia::render('print/label', [
            'presets' => VendorSetting::current()->label_sizes ?? [],
            'labelDefault' => $ticket->serviceType->label_default,
            'brandColor' => VendorSetting::current()->brand_color ?? '#0a7d5a',
            'logo' => VendorSetting::current()->logoUrl(),
            'ticket' => [
                'uuid' => $ticket->uuid,
                'number' => $ticket->number,
                'customer' => $ticket->customer->name,
                'items' => $ticket->items->map(fn (TicketItem $item): array => ['label' => $item->label(), 'identifier' => $item->identifier])->values(),
                'created_at' => $ticket->created_at?->toIso8601String(),
                'qr' => TicketLinks::present($ticket, TicketLinks::SCAN),
            ],
            'shop' => ['name' => $this->shop($context)['name'], 'phone' => $this->shop($context)['phone']],
        ]);
    }

    public function resend(Request $request, Ticket $ticket): RedirectResponse
    {
        VendorAccess::authorize($request->user(), VendorPermission::TicketsView, $ticket);
        VendorAccess::authorize($request->user(), VendorPermission::TicketsUpdate, $ticket);
        abort_unless($ticket->customer->email && ! $ticket->tracking_revoked_at && VendorSetting::current()->tracking_enabled, 422);
        \App\Support\Tickets\TicketNotifier::emailLink($ticket, true);
        Toast::success('Tracking email queued.');

        return to_route('vendor.tickets.show', $ticket);
    }

    public function links(Request $request, Ticket $ticket): RedirectResponse
    {
        VendorAccess::authorize($request->user(), VendorPermission::TicketsView, $ticket);
        VendorAccess::authorize($request->user(), VendorPermission::TicketsUpdate, $ticket);
        $data = $request->validate(['kind' => ['required', 'in:tracking,scan'], 'action' => ['required', 'in:rotate,disable']]);
        DB::transaction(function () use ($ticket, $request, $data): void {
            $locked = Ticket::query()->lockForUpdate()->findOrFail($ticket->id);
            VendorAccess::authorize($request->user(), VendorPermission::TicketsUpdate, $locked);
            $version = $data['kind'].'_version';
            $locked->{$version} = $locked->{$version} + 1;
            $locked->{$data['kind'].'_revoked_at'} = $data['action'] === 'disable' ? now() : null;
            $locked->save();
        });

        return to_route('vendor.tickets.show', $ticket);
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

        \App\Support\Tickets\SaveTicketRecord::handle($ticket, $type, $data, $user);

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

    public function correct(Request $request, Ticket $ticket, int $id): RedirectResponse
    {
        VendorAccess::authorize($request->user(), VendorPermission::TicketsView, $ticket);
        VendorAccess::authorize($request->user(), VendorPermission::TicketsUpdate, $ticket);
        $data = $request->validate(['note' => ['required', 'string', 'max:2000']]);
        $original = $ticket->events()->where('type', 'note')->where('user_id', $request->user()->id)->findOrFail($id);
        $ticket->events()->create([
            'user_id' => $request->user()->id, 'type' => 'note',
            'is_public' => $original->is_public, 'note' => 'Correction: '.$data['note'],
            'data' => ['corrects' => $original->id],
        ]);

        return to_route('vendor.tickets.show', $ticket);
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

    /**
     * Ticket number, customer phone (or its last digits) or an item's identifier.
     *
     * @param  Builder<\Illuminate\Database\Eloquent\Model>  $query
     */
    private function search(Builder $query, string $value): void
    {
        $value = mb_trim($value);
        if ($value === '') {
            return;
        }

        $digits = (string) preg_replace('/\D+/', '', $value);

        $query->where(function (Builder $query) use ($value, $digits): void {
            $query->where('number', 'like', "%{$value}%")
                ->orWhere('problem', 'like', "%{$value}%")
                ->orWhere('item_summary', 'like', "%{$value}%")
                ->orWhereHas('items', fn (Builder $items) => $items->where('identifier', 'like', "%{$value}%"));

            if (mb_strlen($digits) >= 4) {
                $query->orWhereHas('customer', fn (Builder $customer) => $customer->where('phone', 'like', "%{$digits}"));
            }
        });
    }

    private function item(Ticket $ticket, string $uuid): TicketItem
    {
        return $ticket->items()->where('uuid', $uuid)->firstOrFail();
    }

    /**
     * @return array<string, mixed>
     */
    private function customerPayload(VendorCustomer $customer): array
    {
        return [
            'uuid' => $customer->uuid,
            'name' => $customer->name,
            'phone' => $customer->phone,
            'email' => $customer->email,
            'preferred_language' => $customer->preferred_language,
            'recording_consent' => $customer->recording_consent,
        ];
    }

    /**
     * @return array{name: ?string, phone: ?string, email: ?string, address: ?string, tax_number: ?string, logo: ?string, terms: ?string}
     */
    private function shop(VendorContext $context): array
    {
        $settings = VendorSetting::current();
        $vendor = $context->vendor();

        return [
            'name' => $settings->display_name ?: $vendor?->name,
            'phone' => $settings->phone ?: $vendor?->phone,
            'email' => $settings->email ?: $vendor?->email,
            'address' => $settings->address ?: $vendor?->address,
            'tax_number' => $settings->tax_number,
            'logo' => $settings->logoUrl(),
            'terms' => $settings->ticket_terms,
        ];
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
