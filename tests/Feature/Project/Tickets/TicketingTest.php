<?php

declare(strict_types=1);

use App\Enums\AccessScope;
use App\Enums\ProjectRole;
use App\Enums\TicketResolution;
use App\Enums\TicketStatus;
use App\Enums\VendorPermission;
use App\Models\CustomerInvoice;
use App\Models\ServiceType;
use App\Models\Ticket;
use App\Models\TicketItem;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorRole;
use App\Models\VendorSetting;
use App\Support\Tickets\TicketRecords;
use App\Support\Tickets\TicketWorkflow;
use Database\Seeders\DemoVendorSetupSeeder;
use Database\Seeders\PermissionsSeeder;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(PermissionsSeeder::class);
    $this->vendor = Vendor::factory()->create();
    $this->seed(DemoVendorSetupSeeder::class);
    $this->admin = vendorUser($this->vendor, ProjectRole::VendorAdmin);
    $this->type = inVendor($this->vendor, fn () => ServiceType::query()->firstOrFail());
});

it('raises a ticket with its items, creating the customer', function (): void {
    $this->actingAs($this->admin)->post(route('vendor.tickets.store'), intake($this->type, [
        'customer' => ['name' => 'Ravi Kumar', 'phone' => '+971 50 123 4567', 'email' => 'ravi@example.test', 'preferred_language' => 'ar', 'recording_consent' => true],
        'items' => [
            ['item_type' => 'Laptop', 'brand' => 'Dell', 'model' => 'Latitude 5420', 'identifier' => 'SN123', 'accessories' => ['Charger', 'Charger', ''], 'problem' => 'Screen flickers'],
            ['item_type' => 'Charger', 'problem' => null],
        ],
        'intake_note' => 'Customer is in a hurry',
    ]))->assertSessionHasNoErrors()->assertRedirect();

    $ticket = inVendor($this->vendor, fn () => Ticket::query()->with('items', 'customer', 'events')->sole());

    expect($ticket->number)->toBe('QZ-000001')
        ->and($ticket->status)->toBe(TicketStatus::Intake)
        ->and($ticket->items)->toHaveCount(2)
        ->and($ticket->items[0]->accessories)->toBe(['Charger'])
        ->and($ticket->item_summary)->toBe('Laptop · Dell Latitude 5420 (+1 more)')
        ->and($ticket->item_identifier)->toBe('SN123')
        ->and($ticket->problem)->toBe('Screen flickers')
        ->and($ticket->custom_fields)->toBe(['under_warranty' => false])
        ->and($ticket->customer->phone)->toBe('+971501234567')
        ->and($ticket->customer->preferred_language)->toBe('ar')
        ->and($ticket->customer->recording_consent_at)->not->toBeNull()
        ->and($ticket->events->firstWhere('type', 'note')?->note)->toBe('Customer is in a hurry')
        ->and($ticket->events->firstWhere('type', 'note')?->is_public)->toBeFalse();
});

it('numbers tickets with the shop prefix, fixed once the first ticket exists', function (): void {
    $this->actingAs($this->admin)->put(route('vendor.settings.update'), ['brand_color' => '#112233', 'ticket_prefix' => 'AB'])->assertSessionHasNoErrors();
    $this->post(route('vendor.tickets.store'), intake($this->type))->assertSessionHasNoErrors();
    $this->put(route('vendor.settings.update'), ['brand_color' => '#112233', 'ticket_prefix' => 'ZZ'])->assertSessionHasNoErrors();
    $this->post(route('vendor.tickets.store'), intake($this->type))->assertSessionHasNoErrors();

    expect(inVendor($this->vendor, fn () => Ticket::query()->orderBy('id')->pluck('number')->all()))->toBe(['AB-000001', 'AB-000002']);
});

it('needs an item, a problem for the first one, and an email for a new customer', function (): void {
    $this->actingAs($this->admin)
        ->post(route('vendor.tickets.store'), intake($this->type, [
            'customer' => ['name' => 'New', 'phone' => '+971 55 000 1111', 'email' => ''],
            'items' => [['item_type' => '', 'problem' => '']],
            'expected_delivery_on' => now()->subDay()->toDateString(),
        ]))
        ->assertSessionHasErrors(['customer.email', 'items.0.item_type', 'items.0.problem', 'expected_delivery_on']);

    $this->post(route('vendor.tickets.store'), intake($this->type, ['items' => []]))->assertSessionHasErrors('items');
    $this->post(route('vendor.tickets.store'), intake($this->type, ['items' => array_fill(0, 11, ['item_type' => 'Phone', 'problem' => 'x'])]))->assertSessionHasErrors('items');
});

it('validates the service type\'s required custom fields', function (): void {
    inVendor($this->vendor, fn () => $this->type->fields()->create(['label' => 'Odometer', 'key' => 'odometer', 'type' => 'number', 'is_required' => true, 'vendor_id' => $this->vendor->id]));

    $this->actingAs($this->admin)->post(route('vendor.tickets.store'), intake($this->type))->assertSessionHasErrors('custom_fields.odometer');
    $this->post(route('vendor.tickets.store'), intake($this->type, ['custom_fields' => ['odometer' => 1200, 'stray' => 'x']]))->assertSessionHasNoErrors();

    expect(inVendor($this->vendor, fn () => Ticket::query()->sole()->custom_fields))->toBe(['odometer' => 1200]);
});

it('edits items until the repair and removes them until the estimate, keeping the copy on the ticket', function (): void {
    $this->actingAs($this->admin)->post(route('vendor.tickets.store'), intake($this->type));
    $ticket = inVendor($this->vendor, fn () => Ticket::query()->sole());
    $first = inVendor($this->vendor, fn () => $ticket->items()->sole());

    $this->post(route('vendor.tickets.items.store', $ticket), ['item' => ['item_type' => 'Phone', 'brand' => 'Apple', 'identifier' => 'IMEI9', 'problem' => 'No sound']])->assertSessionHasNoErrors();
    $this->delete(route('vendor.tickets.items.destroy', [$ticket, $first->uuid]))->assertSessionHasNoErrors();

    $ticket->refresh();
    expect($ticket->item_summary)->toBe('Phone · Apple')
        ->and($ticket->item_identifier)->toBe('IMEI9')
        ->and($ticket->problem)->toBe('No sound')
        ->and($ticket->version)->toBe(3)
        ->and(inVendor($this->vendor, fn () => TicketItem::query()->withTrashed()->where('ticket_id', $ticket->id)->pluck('position')->all()))->toBe([1, 2]);

    $only = inVendor($this->vendor, fn () => $ticket->items()->sole());
    $this->delete(route('vendor.tickets.items.destroy', [$ticket, $only->uuid]))->assertSessionHasErrors('item');
    // A stale page cannot overwrite a newer change.
    $this->put(route('vendor.tickets.items.update', [$ticket, $only->uuid]), ['item' => ['item_type' => 'Phone', 'problem' => 'x'], 'version' => 1])->assertSessionHasErrors('status');

    advance($this->vendor, $ticket, TicketStatus::Estimate, $this->admin);
    $this->post(route('vendor.tickets.items.store', $ticket), ['item' => ['item_type' => 'Case', 'problem' => null]])->assertSessionHasNoErrors();
    $extra = inVendor($this->vendor, fn () => $ticket->items()->where('item_type', 'Case')->sole());
    $this->delete(route('vendor.tickets.items.destroy', [$ticket, $extra->uuid]))->assertSessionHasErrors('item');

    advance($this->vendor, $ticket, TicketStatus::Repair, $this->admin);
    $this->put(route('vendor.tickets.items.update', [$ticket, $only->uuid]), ['item' => ['item_type' => 'Phone', 'problem' => 'y']])->assertSessionHasErrors('item');
});

it('refuses an item edit that leaves no problem on the ticket', function (): void {
    $this->actingAs($this->admin)->post(route('vendor.tickets.store'), intake($this->type));
    $ticket = inVendor($this->vendor, fn () => Ticket::query()->sole());
    $item = inVendor($this->vendor, fn () => $ticket->items()->sole());

    $this->put(route('vendor.tickets.items.update', [$ticket, $item->uuid]), ['item' => ['item_type' => 'Laptop', 'problem' => '']])->assertSessionHasErrors('item.problem');

    expect($item->refresh()->problem)->toBe('Screen flickers');
});

it('only validates when the item form asks for precognition', function (): void {
    $this->actingAs($this->admin)->post(route('vendor.tickets.store'), intake($this->type));
    $ticket = inVendor($this->vendor, fn () => Ticket::query()->sole());

    $this->withHeaders(['Precognition' => 'true'])
        ->post(route('vendor.tickets.items.store', $ticket), ['item' => ['item_type' => 'Phone', 'problem' => 'x']])
        ->assertNoContent();

    expect(inVendor($this->vendor, fn () => $ticket->items()->count()))->toBe(1);
});

it('walks a ticket from intake to handover through the screens', function (): void {
    $technician = vendorUser($this->vendor, ProjectRole::VendorStaff, 'Technician');
    $ticket = inVendor($this->vendor, fn () => Ticket::factory()->create(['assigned_to' => $technician->id]));
    $move = fn (string $status): TestResponse => $this->post(route('vendor.tickets.transition', $ticket), ['status' => $status]);
    $record = fn (string $type, array $data): TestResponse => $this->post(route('vendor.tickets.record', ['ticket' => $ticket, 'type' => $type]), $data);

    $this->actingAs($this->admin);
    $move('inspection')->assertSessionHasNoErrors();
    $print = fn (string $document): TestResponse => $this->get(route('vendor.tickets.receipt', ['ticket' => $ticket, 'document' => $document]));
    $print('estimate')->assertNotFound();
    $print('handover')->assertNotFound();

    $move('estimate')->assertSessionHasErrors(['status' => 'Record the inspection findings first.']);
    $record('inspection', ['findings' => 'Bad panel'])->assertSessionHasNoErrors();
    $move('estimate')->assertSessionHasNoErrors();
    $record('estimate', ['lines' => [
        ['kind' => 'part', 'description' => 'Panel', 'quantity' => '2', 'unit_price' => '100.10'],
        ['kind' => 'labour', 'description' => 'Fitting', 'quantity' => null, 'unit_price' => '50'],
    ]])->assertSessionHasNoErrors();
    $move('approval')->assertSessionHasNoErrors();
    $move('repair')->assertSessionHasErrors(['status' => "Record the customer's approval first."]);
    $record('approval', ['decision' => 'approved', 'decided_by_name' => 'Ravi', 'channel' => 'phone'])->assertSessionHasNoErrors();
    $move('repair')->assertSessionHasNoErrors();
    $record('repair', ['notes' => 'Replaced'])->assertSessionHasNoErrors();
    $move('testing')->assertSessionHasNoErrors();
    $record('test', ['outcome' => 'failed', 'notes' => 'Still flickers'])->assertSessionHasNoErrors();
    $move('handover')->assertSessionHasErrors('status');
    $move('repair')->assertSessionHasNoErrors();
    // The first repair entry belongs to the earlier visit, so a new one is needed.
    $move('testing')->assertSessionHasErrors(['status' => 'Record the repair work first.']);
    $record('repair', ['notes' => 'Reseated the cable'])->assertSessionHasNoErrors();
    $move('testing')->assertSessionHasNoErrors();
    $record('test', ['outcome' => 'passed'])->assertSessionHasNoErrors();
    $move('handover')->assertSessionHasNoErrors();
    $record('handover', ['collected_by_name' => 'Ravi'])->assertSessionHasNoErrors();

    $ticket = inVendor($this->vendor, fn () => $ticket->fresh());

    expect($ticket->status)->toBe(TicketStatus::Handover)
        ->and($ticket->isOpen())->toBeFalse()
        ->and($ticket->resolution)->toBe(TicketResolution::Repaired)
        ->and($ticket->estimated_cost)->toBe('250.20')
        ->and($ticket->final_amount)->toBe('250.20');

    $this->get(route('vendor.tickets.show', $ticket))->assertInertia(fn (Assert $page): Assert => $page
        ->where('records.estimate.total', '250.20')
        ->where('records.handover.collected_by_name', 'Ravi')
        ->where('forms', []));

    $print('estimate')->assertInertia(fn (Assert $page): Assert => $page
        ->component('print/receipt')->where('estimate.total', '250.20')->missing('estimate.notes')->where('handover', null));
    $print('handover')->assertInertia(fn (Assert $page): Assert => $page
        ->component('print/receipt')->where('handover.collected_by_name', 'Ravi')->missing('handover.notes')->where('estimate', null));
});

it('saves nothing while a form is only being validated as the user types', function (): void {
    $ticket = inVendor($this->vendor, fn () => Ticket::factory()->create());
    advance($this->vendor, $ticket, TicketStatus::Inspection, $this->admin);
    $events = inVendor($this->vendor, fn () => $ticket->events()->count());
    $this->actingAs($this->admin)->withPrecognition();

    foreach ([
        [route('vendor.tickets.record', ['ticket' => $ticket, 'type' => 'inspection']), ['findings' => 'Half typ']],
        [route('vendor.tickets.note', $ticket), ['note' => 'Half typ']],
        [route('vendor.tickets.hold', $ticket), ['reason' => 'waiting_parts']],
        [route('vendor.tickets.assign', $ticket), ['assigned_to' => null]],
    ] as [$url, $data]) {
        $this->post($url, $data)->assertSuccessfulPrecognition();
    }

    expect(inVendor($this->vendor, fn () => [$ticket->events()->count(), $ticket->inspections()->count(), $ticket->fresh()->on_hold]))
        ->toBe([$events, 0, false]);
});

it('adds the shop tax to an estimate', function (): void {
    inVendor($this->vendor, fn () => VendorSetting::current()->update(['tax_percent' => 5]));
    $ticket = inVendor($this->vendor, fn () => Ticket::factory()->create());

    advance($this->vendor, $ticket, TicketStatus::Approval, $this->admin);

    $estimate = inVendor($this->vendor, fn () => $ticket->currentEstimate());

    expect($estimate->tax_amount)->toBe('15.00')->and($estimate->total)->toBe('315.00');
});

it('returns a refused item unrepaired and charges nothing', function (): void {
    $ticket = inVendor($this->vendor, fn () => Ticket::factory()->create());
    advance($this->vendor, $ticket, TicketStatus::Approval, $this->admin);

    inVendor($this->vendor, function () use ($ticket): void {
        TicketRecords::approve($ticket, 'rejected', 'Ravi', 'phone', 'Too dear', $this->admin);
        TicketWorkflow::move($ticket, TicketStatus::Handover, $this->admin);
        TicketRecords::handover($ticket, 'Ravi', null, null, $this->admin);
    });

    expect($ticket->resolution)->toBe(TicketResolution::ReturnedUnrepaired)->and($ticket->final_amount)->toBeNull();
});

it('blocks moves while a ticket is on hold, but still allows cancelling', function (): void {
    $ticket = inVendor($this->vendor, fn () => Ticket::factory()->create());
    advance($this->vendor, $ticket, TicketStatus::Inspection, $this->admin);
    inVendor($this->vendor, fn () => TicketRecords::inspect($ticket, 'Bad panel', $this->admin));

    $this->actingAs($this->admin);
    $this->post(route('vendor.tickets.hold', $ticket), ['reason' => 'waiting_parts'])->assertSessionHasNoErrors();
    $this->post(route('vendor.tickets.transition', $ticket), ['status' => 'estimate'])->assertSessionHasErrors(['status' => 'Release the hold first.']);
    $this->delete(route('vendor.tickets.release', $ticket))->assertSessionHasNoErrors();
    $this->post(route('vendor.tickets.hold', $ticket), ['reason' => 'waiting_customer']);
    $this->post(route('vendor.tickets.transition', $ticket), ['status' => 'cancelled'])->assertSessionHasErrors('note');
    $this->post(route('vendor.tickets.transition', $ticket), ['status' => 'cancelled', 'note' => 'Gave up'])->assertSessionHasNoErrors();

    $ticket = inVendor($this->vendor, fn () => $ticket->fresh());

    expect($ticket->on_hold)->toBeFalse()->and($ticket->isOpen())->toBeFalse();
});

it('ignores a retried move and refuses a stale page', function (): void {
    $ticket = inVendor($this->vendor, fn () => Ticket::factory()->create(['assigned_to' => $this->admin->id]));
    $payload = ['status' => 'inspection', 'version' => 1, 'idempotency_key' => 'tap-1'];

    $this->actingAs($this->admin);
    $this->post(route('vendor.tickets.transition', $ticket), $payload)->assertSessionHasNoErrors();
    $this->post(route('vendor.tickets.transition', $ticket), $payload)->assertSessionHasNoErrors();
    $this->post(route('vendor.tickets.transition', $ticket), ['status' => 'cancelled', 'note' => 'x', 'version' => 1])->assertSessionHasErrors('status');

    expect(inVendor($this->vendor, fn () => $ticket->events()->count()))->toBe(1);
});

it('reopens a closed ticket only with a reason and the permission', function (): void {
    $receptionist = vendorUser($this->vendor, ProjectRole::VendorStaff, 'Receptionist');
    $manager = vendorUser($this->vendor, ProjectRole::VendorStaff, 'Manager');
    $ticket = inVendor($this->vendor, fn () => Ticket::factory()->create());
    inVendor($this->vendor, fn () => TicketWorkflow::move($ticket, TicketStatus::Cancelled, $this->admin, ['note' => 'Mistake']));

    $this->actingAs($receptionist)->post(route('vendor.tickets.transition', $ticket), ['status' => 'intake', 'note' => 'Back'])->assertForbidden();
    $this->actingAs($manager)->post(route('vendor.tickets.transition', $ticket), ['status' => 'intake'])->assertSessionHasErrors('note');
    $this->post(route('vendor.tickets.transition', $ticket), ['status' => 'intake', 'note' => 'Came back'])->assertSessionHasNoErrors();

    $ticket = inVendor($this->vendor, fn () => $ticket->fresh());

    expect($ticket->isOpen())->toBeTrue()->and($ticket->resolution)->toBeNull();
});

it('lets a technician see and work only on assigned tickets', function (): void {
    $technician = vendorUser($this->vendor, ProjectRole::VendorStaff, 'Technician');
    [$mine, $theirs] = inVendor($this->vendor, fn (): array => [
        Ticket::factory()->create(['assigned_to' => $technician->id]),
        Ticket::factory()->create(),
    ]);
    advance($this->vendor, $mine, TicketStatus::Inspection, $this->admin);
    advance($this->vendor, $theirs, TicketStatus::Inspection, $this->admin);
    inVendor($this->vendor, fn () => $theirs->update(['assigned_to' => null]));

    $this->actingAs($technician)->get(route('vendor.tickets.show', $mine))
        ->assertInertia(fn (Assert $page): Assert => $page->where('forms', ['inspection']));
    $this->get(route('vendor.tickets.show', $theirs))->assertForbidden();
    $this->get(route('vendor.tickets.create'))->assertForbidden();
    $this->post(route('vendor.tickets.record', ['ticket' => $mine, 'type' => 'inspection']), ['findings' => 'ok'])->assertSessionHasNoErrors();
    $this->post(route('vendor.tickets.record', ['ticket' => $theirs, 'type' => 'inspection']), ['findings' => 'ok'])->assertForbidden();
    $this->get(route('vendor.service-types.index'))->assertForbidden();
});

it('hides another vendor\'s tickets', function (): void {
    $other = Vendor::factory()->create();
    $this->seed(DemoVendorSetupSeeder::class);
    $foreign = inVendor($other, fn () => Ticket::factory()->create());

    $this->actingAs($this->admin)->get(route('vendor.tickets.show', $foreign))->assertNotFound();
});

it('builds a service type with custom fields, archiving a field that is left out', function (): void {
    $this->actingAs($this->admin)->post(route('vendor.service-types.store'), [
        'name' => 'Car service',
        'status' => true,
        'description' => null,
        'item_identifier_label' => 'Plate number',
        'fields' => [
            ['label' => 'Odometer', 'type' => 'number', 'is_required' => true, 'is_public' => false, 'options' => null, 'help' => null],
            ['label' => 'Fuel level', 'type' => 'select', 'is_required' => false, 'is_public' => true, 'options' => "Empty\nHalf\nFull", 'help' => null],
        ],
    ])->assertSessionHasNoErrors()->assertRedirect();

    $type = inVendor($this->vendor, fn () => ServiceType::query()->where('name', 'Car service')->with('fields')->sole());

    expect($type->key)->toBe('car_service')
        ->and($type->item_identifier_label)->toBe('Plate number')
        ->and($type->fields->pluck('key')->all())->toBe(['odometer', 'fuel_level'])
        ->and($type->fields[1]->options)->toBe(['Empty', 'Half', 'Full'])
        ->and($type->fields[1]->is_public)->toBeTrue();

    $this->put(route('vendor.service-types.update', $type), [
        'name' => 'Car service', 'status' => true, 'item_identifier_label' => 'Plate number',
        'fields' => [['uuid' => $type->fields[1]->uuid, 'label' => 'Fuel', 'type' => 'text', 'is_required' => false, 'options' => "Empty\nFull"]],
    ])->assertSessionHasNoErrors();

    $fields = inVendor($this->vendor, fn () => $type->fields()->get());
    expect($fields->firstWhere('key', 'odometer')->status)->toBe(0)
        ->and($fields->firstWhere('key', 'fuel_level')->type->value)->toBe('select')
        ->and($fields->firstWhere('key', 'fuel_level')->label)->toBe('Fuel');
});

it('keeps at least one service type switched on', function (): void {
    $this->actingAs($this->admin)
        ->put(route('vendor.service-types.update', $this->type), ['name' => $this->type->name, 'status' => false, 'item_identifier_label' => 'Serial number', 'fields' => []])
        ->assertSessionHasErrors('status');
});

it('saves role permissions under their flat keys', function (): void {
    $role = inVendor($this->vendor, fn () => VendorRole::query()->where('name', 'Technician')->sole());

    $this->actingAs($this->admin)->put(route('vendor.roles.update', $role), [
        'name' => 'Technician',
        'permissions' => [
            'tickets' => ['view' => 'all', 'create' => 'none', 'update' => 'all', 'assign' => 'none', 'reopen' => 'none'],
            'customers' => 'all',
            'inspection' => ['record' => 'all'],
            'estimate' => ['create' => 'none'],
            'approval' => ['record' => 'none'],
            'repair' => ['record' => 'all'],
            'test' => ['record' => 'all'],
            'handover' => ['record' => 'none'],
        ],
    ])->assertSessionHasNoErrors();

    $role = inVendor($this->vendor, fn () => $role->fresh());

    expect($role->permissions)->toMatchArray(['tickets.view' => 'all', 'tickets.update' => 'all', 'customers' => 'all'])
        ->and($role->scopeFor(VendorPermission::TicketsView))->toBe(AccessScope::All);
});

it('adds staff with a vendor role, within the plan limit', function (): void {
    $role = inVendor($this->vendor, fn () => VendorRole::query()->where('name', 'Technician')->sole());

    $this->actingAs($this->admin)->post(route('vendor.staff.store'), [
        'name' => 'Sam Tech',
        'status' => true,
        'email' => 'sam@shop.test',
        'password' => 'Str0ng!Passw0rd#2027',
        'vendor_role_id' => $role->uuid,
        'job_title' => 'Technician',
        'phone' => null,
    ])->assertSessionHasNoErrors();

    $sam = User::query()->where('email', 'sam@shop.test')->sole();

    expect($sam->vendor_id)->toBe($this->vendor->id)
        ->and($sam->hasRole(ProjectRole::VendorStaff->value))->toBeTrue();
});

it('renders every Vendor App page for the Vendor Admin', function (): void {
    $ticket = inVendor($this->vendor, fn () => Ticket::factory()->create()->load('customer'));

    $this->actingAs($this->admin);

    foreach ([
        route('vendor.tickets.index'),
        route('vendor.tickets.create'),
        route('vendor.tickets.create', ['type' => $this->type->uuid, 'customer' => $ticket->customer->uuid]),
        route('vendor.tickets.show', $ticket),
        route('vendor.customers.index'),
        route('vendor.customers.show', $ticket->customer),
        route('vendor.tickets.receipt', $ticket),
        route('vendor.tickets.label', $ticket),
        route('vendor.service-types.index'),
        route('vendor.service-types.create'),
        route('vendor.service-types.edit', $this->type),
        route('vendor.roles.index'),
        route('vendor.staff.index'),
        route('vendor.settings.edit'),
    ] as $url) {
        $this->get($url)->assertOk();
    }
});

it('shows open tickets on a board by step, with only the moves this user may make', function (): void {
    $technician = vendorUser($this->vendor, ProjectRole::VendorStaff, 'Technician');
    [$mine, $closed] = inVendor($this->vendor, fn (): array => [
        Ticket::factory()->create(['assigned_to' => $technician->id]),
        Ticket::factory()->create(),
    ]);
    inVendor($this->vendor, fn () => TicketWorkflow::move($closed, TicketStatus::Cancelled, $this->admin, ['note' => 'Gone']));

    $this->actingAs($this->admin)->get(route('vendor.tickets.board'))
        ->assertInertia(fn (Assert $page): Assert => $page->component('vendor/tickets/board')
            ->has('columns', 7)
            ->has('columns.0.tickets', 1)
            ->where('columns.0.tickets.0.number', $mine->number)
            ->where('columns.0.tickets.0.moves.0', ['to' => 'inspection', 'label' => 'Start inspection', 'blocked_by' => []]));

    // Starting inspection is a desk job, so the technician sees the card without it.
    $this->actingAs($technician)->get(route('vendor.tickets.board'))
        ->assertInertia(fn (Assert $page): Assert => $page->where('columns.0.tickets.0.moves', []));
});

it('keeps priority from intake and filters the list by state', function (): void {
    $this->actingAs($this->admin);
    $this->post(route('vendor.tickets.store'), intake($this->type, ['priority' => 'urgent']))->assertSessionHasNoErrors();
    inVendor($this->vendor, fn () => Ticket::query()->sole()->update(['expected_delivery_on' => now()->subDays(3)->toDateString()]));
    inVendor($this->vendor, fn () => Ticket::factory()->create(['assigned_to' => $this->admin->id]));

    $filtered = fn (string $filter): Closure => fn (Assert $page): Assert => $page->loadDeferredProps(fn (Assert $reload): Assert => $reload
        ->has('tickets.rows', 1)
        ->where('tickets.rows.0.priority', 'urgent')
        ->where('tickets.rows.0.overdue', true));

    foreach (['state' => 'overdue', 'priority' => 'urgent'] as $key => $value) {
        $this->get(route('vendor.tickets.index', ['filter' => [$key => $value]]))->assertInertia($filtered($key));
    }
});

it('numbers invoices per shop and only permits a replacement after cancellation', function (): void {
    $ticket = inVendor($this->vendor, function (): Ticket {
        VendorSetting::current()->update(['tax_percent' => 5]);

        return Ticket::factory()->create();
    });
    $this->actingAs($this->admin);
    $index = route('vendor.tickets.invoices.index', $ticket);
    $settings = route('vendor.tickets.invoices.settings', $ticket);
    $data = [
        'customer' => 'Ravi',
        'lines' => [['description' => 'Labour', 'quantity' => '1.50', 'unit_price' => '10.01']],
        'total' => '0.01',
    ];

    $this->post($index, $data)->assertForbidden();
    $this->put($settings, ['enabled' => 1])->assertRedirect($index);
    $this->post($index, $data)->assertRedirect();
    $invoice = inVendor($this->vendor, fn () => CustomerInvoice::query()->sole());
    $show = route('vendor.tickets.invoices.show', [$ticket, $invoice->id]);
    $this->get($show)->assertOk()->assertSee('INV-0001')->assertSee('15.77');
    $this->post($index, $data)->assertSessionHasErrors('lines');

    $cancel = route('vendor.tickets.invoices.cancel', [$ticket, $invoice->id]);
    $this->post($cancel)->assertSessionHasErrors('reason');
    $this->post($cancel, ['reason' => 'Correction'])->assertRedirect($index);
    $this->post($index, $data)->assertRedirect();
    $this->put($settings, ['enabled' => 0])->assertRedirect($index);
    $this->get($index)->assertOk()->assertSee('INV-0002')->assertSee('INV-0001');
    $this->get($show)->assertOk()->assertSee('Cancelled on');
});
