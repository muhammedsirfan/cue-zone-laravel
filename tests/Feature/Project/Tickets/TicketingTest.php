<?php

declare(strict_types=1);

use App\Enums\AccessScope;
use App\Enums\ProjectRole;
use App\Enums\TicketStatus;
use App\Enums\VendorPermission;
use App\Models\ServiceDevice;
use App\Models\ServiceTemplate;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorRole;
use Database\Seeders\DemoVendorSetupSeeder;
use Database\Seeders\PermissionsSeeder;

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
        ->and($ticket->status)->toBe(TicketStatus::Received)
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

it('moves a ticket through the workflow and needs details for each step', function (): void {
    $ticket = inVendor($this->vendor, fn () => Ticket::factory()->create());

    $this->actingAs($this->admin);
    $this->post(route('vendor.tickets.transition', $ticket), ['status' => 'diagnosed'])->assertSessionHasErrors(['diagnosis', 'estimated_cost']);
    $this->post(route('vendor.tickets.transition', $ticket), ['status' => 'diagnosed', 'diagnosis' => 'Bad panel', 'estimated_cost' => '450'])->assertSessionHasNoErrors();
    $this->post(route('vendor.tickets.transition', $ticket), ['status' => 'in_repair'])->assertSessionHasNoErrors();
    $this->post(route('vendor.tickets.transition', $ticket), ['status' => 'ready'])->assertSessionHasErrors('final_amount');
    $this->post(route('vendor.tickets.transition', $ticket), ['status' => 'ready', 'final_amount' => '400'])->assertSessionHasNoErrors();

    $ticket = inVendor($this->vendor, fn () => $ticket->fresh('events'));

    expect($ticket->status)->toBe(TicketStatus::Ready)
        ->and($ticket->decision)->toBe('approved')
        ->and($ticket->final_amount)->toBe('400.00')
        ->and($ticket->events)->toHaveCount(3);
});

it('lets a mistaken move be undone with a reason, and logs both', function (): void {
    $technician = vendorUser($this->vendor, ProjectRole::VendorStaff, 'Technician');
    $ticket = inVendor($this->vendor, fn () => Ticket::factory()->create(['assigned_to' => $technician->id]));

    $this->actingAs($technician);
    $this->post(route('vendor.tickets.transition', $ticket), ['status' => 'delivered'])->assertSessionHasNoErrors();
    $this->post(route('vendor.tickets.transition', $ticket), ['status' => 'received'])->assertSessionHasErrors('note');
    $this->post(route('vendor.tickets.transition', $ticket), ['status' => 'received', 'note' => 'Clicked the wrong status'])->assertSessionHasNoErrors();

    $ticket = inVendor($this->vendor, fn () => $ticket->fresh('events'));

    expect($ticket->status)->toBe(TicketStatus::Received)
        ->and($ticket->closed_at)->toBeNull()
        ->and($ticket->events->sortBy('id')->pluck('to_status')->all())->toBe(['delivered', 'received'])
        ->and($ticket->events->sortByDesc('id')->first()->note)->toBe('Clicked the wrong status');
});

it('lets a technician see and work only on assigned tickets', function (): void {
    $technician = vendorUser($this->vendor, ProjectRole::VendorStaff, 'Technician');
    [$mine, $theirs] = inVendor($this->vendor, fn (): array => [
        Ticket::factory()->create(['assigned_to' => $technician->id]),
        Ticket::factory()->create(),
    ]);

    $this->actingAs($technician)->get(route('vendor.tickets.show', $mine))->assertOk();
    $this->get(route('vendor.tickets.show', $theirs))->assertForbidden();
    $this->get(route('vendor.tickets.create'))->assertForbidden();
    $this->post(route('vendor.tickets.transition', $mine), ['status' => 'in_repair'])->assertSessionHasNoErrors();
    $this->post(route('vendor.tickets.transition', $theirs), ['status' => 'in_repair'])->assertForbidden();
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
            'tickets' => ['view' => 'all', 'create' => 'none', 'update' => 'all', 'assign' => 'none'],
            'customers' => 'all',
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
