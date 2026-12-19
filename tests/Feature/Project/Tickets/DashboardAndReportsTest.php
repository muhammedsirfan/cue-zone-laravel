<?php

declare(strict_types=1);

use App\Enums\ProjectRole;
use App\Enums\TicketStatus;
use App\Models\Plan;
use App\Models\ServiceType;
use App\Models\Subscription;
use App\Models\Ticket;
use App\Models\Vendor;
use App\Support\Tickets\TicketRecords;
use Database\Seeders\DemoVendorSetupSeeder;
use Database\Seeders\PermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;
use Maatwebsite\Excel\Facades\Excel;

beforeEach(function (): void {
    $this->seed(PermissionsSeeder::class);
    $this->vendor = Vendor::factory()->create(['timezone' => 'Asia/Dubai']);
    Subscription::factory()->for($this->vendor)->create(['plan_id' => Plan::factory()->create(['features' => ['reports']])->id]);
    $this->seed(DemoVendorSetupSeeder::class);
    $this->admin = vendorUser($this->vendor, ProjectRole::VendorAdmin);
    $this->technician = vendorUser($this->vendor, ProjectRole::VendorStaff, 'Technician');
    $type = inVendor($this->vendor, fn () => ServiceType::query()->firstOrFail());

    $this->actingAs($this->admin);
    $this->post(route('vendor.tickets.store'), intake($type, ['assigned_to' => $this->technician->uuid]))->assertSessionHasNoErrors();
    $this->post(route('vendor.tickets.store'), intake($type, ['customer' => ['name' => 'Asha', 'phone' => '+919876543210', 'email' => 'asha@example.test']]))->assertSessionHasNoErrors();

    [$this->late, $this->done] = inVendor($this->vendor, fn () => Ticket::query()->oldest('id')->get()->all());
    // A promise already missed: intake refuses a past date, so set it afterwards.
    inVendor($this->vendor, fn () => $this->late->update(['expected_delivery_on' => now()->subDays(2)->toDateString()]));

    advance($this->vendor, $this->done, TicketStatus::Handover, $this->admin);
    inVendor($this->vendor, fn () => TicketRecords::handover($this->done, 'Asha', '150', null, $this->admin));
});

it('shows the shop its open, overdue and per-person counts', function (): void {
    $this->get(route('vendor.dashboard'))
        ->assertInertia(fn (Assert $page): Assert => $page->loadDeferredProps(fn (Assert $reload): Assert => $reload
            ->where('stats.open', 1)
            ->where('stats.overdue', 1)
            ->where('stats.receivedToday', 2)
            ->where('stats.overdueTickets.0.number', $this->late->number)
            ->where('stats.workload.0', ['name' => $this->technician->name, 'open' => 1])));
});

it('shows a technician only their own tickets and no workload', function (): void {
    $this->actingAs($this->technician)->get(route('vendor.dashboard'))
        ->assertInertia(fn (Assert $page): Assert => $page->loadDeferredProps(fn (Assert $reload): Assert => $reload
            ->where('stats.open', 1)
            ->where('stats.workload', null)));
});

it('reports tickets and revenue for the period, by technician and service type', function (): void {
    $this->get(route('vendor.reports.index'))
        ->assertInertia(fn (Assert $page): Assert => $page->component('vendor/reports/index')
            ->where('included', true)
            ->loadDeferredProps(fn (Assert $reload): Assert => $reload
                ->where('report.totals.received', 2)
                ->where('report.totals.delivered', 1)
                ->where('report.totals.revenue', '150.00')
                ->where('report.serviceTypes.0', ['name' => 'Laptop repair', 'received' => 2, 'delivered' => 1, 'revenue' => '150.00'])
                ->where('report.technicians', fn ($rows): bool => collect($rows)->firstWhere('name', $this->technician->name)['received'] === 1)));
});

it('exports the report to Excel', function (): void {
    Excel::fake();

    $this->get(route('vendor.reports.export', ['from' => now()->startOfMonth()->toDateString(), 'to' => now()->toDateString()]))->assertOk();

    Excel::assertDownloaded('report-'.now()->startOfMonth()->toDateString().'-to-'.now()->toDateString().'.xlsx');
});

it('keeps reports to plans that include them and to the Vendor Admin', function (): void {
    $this->actingAs($this->technician)->get(route('vendor.reports.index'))->assertForbidden();

    $this->vendor->subscription->plan->update(['features' => []]);

    $this->actingAs($this->admin)->get(route('vendor.reports.index'))->assertInertia(fn (Assert $page): Assert => $page->where('included', false)->where('report', null));
    $this->get(route('vendor.reports.export'))->assertForbidden();
});

it('gives the Super Admin ticket counts per vendor and nothing more', function (): void {
    $this->actingAs(actingAsAdmin())->get(route('admin.dashboard'))
        ->assertInertia(fn (Assert $page): Assert => $page->loadDeferredProps(fn (Assert $reload): Assert => $reload
            ->where('ticketsByVendor', fn ($rows): bool => collect($rows)->firstWhere('uuid', $this->vendor->uuid) === [
                'vendor' => $this->vendor->name, 'uuid' => $this->vendor->uuid, 'total' => 2, 'open' => 1, 'thisMonth' => 2,
            ])))
        ->assertDontSee($this->late->number);
});
