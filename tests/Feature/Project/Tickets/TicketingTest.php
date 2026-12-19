<?php

declare(strict_types=1);

use App\Enums\AccessScope;
use App\Enums\ProjectRole;
use App\Enums\TicketResolution;
use App\Enums\TicketStatus;
use App\Enums\VendorPermission;
use App\Models\ServiceDevice;
use App\Models\ServiceTemplate;
use App\Models\Ticket;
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
    $this->template = inVendor($this->vendor, fn () => ServiceTemplate::query()->firstOrFail());
});

it('raises a ticket, creating the customer and a QR device', function (): void {
    $this->actingAs($this->admin)->post(route('vendor.tickets.store'), intake($this->template))->assertRedirect();

    $ticket = inVendor($this->vendor, fn () => Ticket::query()->with('device', 'customer')->sole());

    expect($ticket->number)->toStartWith('TKT-')
        ->and($ticket->status)->toBe(TicketStatus::Intake)
        ->and($ticket->device->code)->toStartWith('DEV-')
        ->and($ticket->device->serial)->toBe('SN123')
        ->and(mb_strlen($ticket->device->qr_token))->toBe(40)
        ->and($ticket->customer->phone)->toBe('+971501234567')
        ->and($ticket->visit_details['accessories'])->toBe(['Charger']);
});

it('validates the template fields', function (): void {
    $this->actingAs($this->admin)
        ->post(route('vendor.tickets.store'), intake($this->template, ['device' => ['brand' => 'Nokia']]))
        ->assertSessionHasErrors(['device.brand', 'device.model']);
});

it('allows one open ticket per device unless the Vendor Admin overrides', function (): void {
    $this->actingAs($this->admin)->post(route('vendor.tickets.store'), intake($this->template));
    $device = inVendor($this->vendor, fn () => ServiceDevice::query()->sole());

    $this->post(route('vendor.tickets.store'), intake($this->template, ['device_id' => $device->uuid]))
        ->assertSessionHasErrors('device_id');

    $this->post(route('vendor.tickets.store'), intake($this->template, ['device_id' => $device->uuid, 'allow_second_open' => true]))
        ->assertSessionHasNoErrors();

    expect(inVendor($this->vendor, fn () => Ticket::query()->count()))->toBe(2);
});

it('walks a ticket from intake to handover through the screens', function (): void {
    $technician = vendorUser($this->vendor, ProjectRole::VendorStaff, 'Technician');
    $ticket = inVendor($this->vendor, fn () => Ticket::factory()->create(['assigned_to' => $technician->id]));
    $move = fn (string $status): TestResponse => $this->post(route('vendor.tickets.transition', $ticket), ['status' => $status]);
    $record = fn (string $type, array $data): TestResponse => $this->post(route('vendor.tickets.record', ['ticket' => $ticket, 'type' => $type]), $data);

    $this->actingAs($this->admin);
    $move('inspection')->assertSessionHasNoErrors();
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
    $this->get(route('vendor.templates.index'))->assertForbidden();
});

it('hides another vendor\'s tickets', function (): void {
    $other = Vendor::factory()->create();
    $this->seed(DemoVendorSetupSeeder::class);
    $foreign = inVendor($other, fn () => Ticket::factory()->create());

    $this->actingAs($this->admin)->get(route('vendor.tickets.show', $foreign))->assertNotFound();
});

it('builds a template with custom fields', function (): void {
    $this->actingAs($this->admin)->post(route('vendor.templates.store'), [
        'name' => 'Car Service',
        'status' => true,
        'description' => null,
        'fields' => [
            ['label' => 'Plate number', 'type' => 'text', 'scope' => 'device', 'is_required' => true, 'options' => null, 'help' => null],
            ['label' => 'Fuel level', 'type' => 'select', 'scope' => 'visit', 'is_required' => false, 'options' => "Empty\nHalf\nFull", 'help' => null],
        ],
    ])->assertSessionHasNoErrors()->assertRedirect();

    $template = inVendor($this->vendor, fn () => ServiceTemplate::query()->where('name', 'Car Service')->with('fields')->sole());

    expect($template->fields->pluck('key')->all())->toBe(['plate_number', 'fuel_level'])
        ->and($template->fields[1]->options)->toBe(['Empty', 'Half', 'Full']);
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
    $ticket = inVendor($this->vendor, fn () => Ticket::factory()->create()->load('customer', 'device'));

    $this->actingAs($this->admin);

    foreach ([
        route('vendor.tickets.index'),
        route('vendor.tickets.create'),
        route('vendor.tickets.create', ['template' => $this->template->uuid]),
        route('vendor.tickets.show', $ticket),
        route('vendor.customers.index'),
        route('vendor.customers.show', $ticket->customer),
        route('vendor.devices.show', $ticket->device),
        route('vendor.templates.index'),
        route('vendor.templates.create'),
        route('vendor.templates.edit', $this->template),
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
    $this->post(route('vendor.tickets.store'), intake($this->template, ['priority' => 'urgent', 'expected_delivery_on' => now()->subDays(3)->toDateString()]))
        ->assertSessionHasNoErrors();
    inVendor($this->vendor, fn () => Ticket::factory()->create(['assigned_to' => $this->admin->id]));

    $filtered = fn (string $filter): Closure => fn (Assert $page): Assert => $page->loadDeferredProps(fn (Assert $reload): Assert => $reload
        ->has('tickets.rows', 1)
        ->where('tickets.rows.0.priority', 'urgent')
        ->where('tickets.rows.0.overdue', true));

    foreach (['state' => 'overdue', 'priority' => 'urgent'] as $key => $value) {
        $this->get(route('vendor.tickets.index', ['filter' => [$key => $value]]))->assertInertia($filtered($key));
    }
});
