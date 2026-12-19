<?php

declare(strict_types=1);

use App\Enums\ProjectRole;
use App\Enums\TicketStatus;
use App\Enums\VendorStatus;
use App\Http\Controllers\Vendor\ServiceTypeController;
use App\Models\Industry;
use App\Models\Plan;
use App\Models\ServiceType;
use App\Models\Ticket;
use App\Models\Vendor;
use App\Models\VendorRole;
use App\Support\Tickets\TicketLinks;
use App\Support\Tickets\TicketWorkflow;
use Database\Seeders\DemoVendorSetupSeeder;
use Database\Seeders\PermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(PermissionsSeeder::class);
    $this->vendor = Vendor::factory()->create();
    $this->seed(DemoVendorSetupSeeder::class);
    $this->admin = vendorUser($this->vendor, ProjectRole::VendorAdmin);
    $type = inVendor($this->vendor, fn () => ServiceType::query()->firstOrFail());

    $this->actingAs($this->admin)->post(route('vendor.tickets.store'), intake($type, ['custom_fields' => ['under_warranty' => true, 'device_password' => '1234']]));
    $this->ticket = inVendor($this->vendor, fn () => Ticket::query()->sole());
    $this->track = TicketLinks::token($this->ticket, TicketLinks::TRACK);
    $this->scan = TicketLinks::token($this->ticket, TicketLinks::SCAN);
    auth()->logout();
});

it('signs separate tracking and scan links that round-trip', function (): void {
    expect(mb_strlen($this->track))->toBe(39)
        ->and($this->track)->not->toBe($this->scan)
        ->and(TicketLinks::resolve($this->track, TicketLinks::TRACK)?->id)->toBe($this->ticket->id)
        ->and(TicketLinks::resolve($this->scan, TicketLinks::SCAN)?->id)->toBe($this->ticket->id)
        // A scan token is not a tracking token, and a changed byte breaks the signature.
        ->and(TicketLinks::resolve($this->scan, TicketLinks::TRACK))->toBeNull()
        ->and(TicketLinks::resolve(mb_substr($this->track, 0, -1).($this->track[38] === 'A' ? 'B' : 'A'), TicketLinks::TRACK))->toBeNull();
});

it('prints the tracking QR on the receipt and the scan QR on the label, without secrets', function (): void {
    $this->actingAs($this->admin)->get(route('vendor.tickets.show', $this->ticket))
        ->assertInertia(fn (Assert $page): Assert => $page->where('ticket.tracking_url', route('tracking.show', $this->track)));

    $this->get(route('vendor.tickets.receipt', $this->ticket))
        ->assertInertia(fn (Assert $page): Assert => $page->component('print/receipt')
            ->where('ticket.number', $this->ticket->number)
            ->where('ticket.qr.url', route('tracking.show', $this->track))
            ->where('ticket.qr.svg', fn (string $svg): bool => str_starts_with($svg, '<svg'))
            ->where('ticket.custom_fields', fn ($rows): bool => collect($rows)->doesntContain('label', 'Device password')));

    $this->get(route('vendor.tickets.label', $this->ticket))
        ->assertInertia(fn (Assert $page): Assert => $page->component('print/label')->where('ticket.qr.url', route('scan.show', $this->scan)));
});

it('shows the customer one ticket from the link, with only public fields and no internal notes', function (): void {
    inVendor($this->vendor, function (): void {
        TicketWorkflow::note($this->ticket, 'Customer was rude', $this->admin);
        TicketWorkflow::note($this->ticket, 'Parts ordered', $this->admin, true);
    });
    advance($this->vendor, $this->ticket, TicketStatus::Approval, $this->admin);
    auth()->logout();

    $this->get(route('tracking.show', ['token' => $this->track, 'lang' => 'ar']))
        ->assertHeader('Referrer-Policy', 'no-referrer')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertInertia(fn (Assert $page): Assert => $page->component('public/tracking')
            ->where('locale', 'ar')
            ->where('ticket.number', $this->ticket->number)
            ->where('ticket.status_label', 'بانتظار موافقتك')
            ->where('ticket.items.0.label', 'Laptop · Dell Latitude 5420')
            ->where('ticket.details', [['label' => 'Under warranty', 'value' => 'Yes']])
            ->where('ticket.estimate', fn (string $estimate): bool => str_ends_with($estimate, '300.00'))
            ->where('ticket.can_decide', true)
            ->has('ticket.notes', 1)
            ->missing('ticket.customer'))
        ->assertDontSee('Customer was rude')
        ->assertDontSee('1234');
});

it('lets the link holder answer the estimate once, and ask for a call back', function (): void {
    advance($this->vendor, $this->ticket, TicketStatus::Approval, $this->admin);
    auth()->logout();

    $this->post(route('tracking.decision', $this->track), ['decision' => 'approved'])->assertRedirect(route('tracking.show', $this->track));
    $this->post(route('tracking.decision', $this->track), ['decision' => 'rejected'])->assertStatus(409);
    $this->post(route('tracking.callback', $this->track), ['note' => 'Call after 5'])->assertRedirect();

    $ticket = inVendor($this->vendor, fn () => $this->ticket->fresh(['approvals', 'callbacks']));
    expect($ticket->approvals->sole()->channel)->toBe('tracking_link')
        ->and($ticket->callbacks->sole()->note)->toBe('Call after 5');
});

it('goes quiet when the link is revoked, forged, or the shop is suspended', function (): void {
    $this->get(route('tracking.show', str_repeat('A', 39)))->assertNotFound();
    $this->get('/t/short')->assertNotFound();

    inVendor($this->vendor, fn () => $this->ticket->update(['tracking_version' => 2]));
    $this->get(route('tracking.show', $this->track))->assertNotFound();

    $fresh = TicketLinks::token($this->ticket->refresh(), TicketLinks::TRACK);
    $this->get(route('tracking.show', $fresh))->assertOk();

    inVendor($this->vendor, fn () => $this->ticket->update(['tracking_revoked_at' => now()]));
    $this->get(route('tracking.show', $fresh))->assertNotFound();

    inVendor($this->vendor, fn () => $this->ticket->update(['tracking_revoked_at' => null]));
    $this->vendor->update(['status' => VendorStatus::Suspended]);
    $this->get(route('tracking.show', $fresh))->assertNotFound();
});

it('opens a scanned label only for staff of the shop', function (): void {
    $this->get(route('scan.show', $this->scan))->assertRedirect(route('login'));

    $this->actingAs($this->admin)->get(route('scan.show', $this->scan))
        ->assertRedirect(route('vendor.tickets.show', $this->ticket));

    $other = Vendor::factory()->create();
    $this->actingAs(vendorUser($other, ProjectRole::VendorAdmin))->get(route('scan.show', $this->scan))
        ->assertInertia(fn (Assert $page): Assert => $page->component('public/scan-not-here'));

    // A reprinted label raises the scan version; the old one stops working.
    inVendor($this->vendor, fn () => $this->ticket->update(['scan_version' => 2]));
    $this->actingAs($this->admin)->get(route('scan.show', $this->scan))
        ->assertInertia(fn (Assert $page): Assert => $page->component('public/scan-not-here'));
});

it('keeps another vendor\'s ticket out of reach of the print pages', function (): void {
    $other = Vendor::factory()->create();

    $this->actingAs(vendorUser($other, ProjectRole::VendorAdmin))->get(route('vendor.tickets.receipt', $this->ticket))->assertNotFound();
    $this->get(route('vendor.tickets.label', $this->ticket))->assertNotFound();
});

it('edits a customer and refuses a phone number another customer has', function (): void {
    $customer = $this->ticket->customer;
    inVendor($this->vendor, fn () => App\Models\VendorCustomer::factory()->create(['phone' => '+971559999999']));

    $this->actingAs($this->admin)->put(route('vendor.customers.update', $customer), [
        'name' => 'Ravi K', 'phone' => '+971 55 999 9999', 'email' => null, 'preferred_language' => 'hi', 'recording_consent' => true,
    ])->assertSessionHasErrors('phone');

    $this->put(route('vendor.customers.update', $customer), [
        'name' => 'Ravi K', 'phone' => '+971 50 123 4567', 'email' => 'r@example.test', 'preferred_language' => 'hi', 'recording_consent' => true,
    ])->assertSessionHasNoErrors();

    $customer->refresh();
    expect($customer->name)->toBe('Ravi K')
        ->and($customer->preferred_language)->toBe('hi')
        ->and($customer->recording_consent_at)->not->toBeNull();

    $this->getJson(route('vendor.customers.lookup', ['phone' => '+971501234567']))
        ->assertJsonPath('customer.name', 'Ravi K')
        ->assertJsonPath('customer.recent.0.number', $this->ticket->number);
});

it('splits comma-separated field options and drops stray commas', function (): void {
    expect(ServiceTypeController::splitOptions("Display,\nCharger, Bag, Battery,\n\nBag"))->toBe(['Display', 'Charger', 'Bag', 'Battery']);
});

it('gives a newly onboarded vendor an industry service type but no roles', function (): void {
    $this->seed(Database\Seeders\PlatformSeeder::class);
    $superAdmin = actingAsAdmin();

    $this->actingAs($superAdmin)->post(route('admin.vendors.store'), [
        'name' => 'Speedy Garage',
        'industry_id' => Industry::query()->where('name', 'Vehicle workshop')->value('uuid'),
        'plan_id' => Plan::query()->where('name', 'Standard')->value('uuid'),
        'offer_id' => null,
        'country_code' => 'AE',
        'currency' => 'AED',
        'timezone' => 'Asia/Dubai',
        'starts_on' => now()->toDateString(),
        'grace_days' => 5,
        'admin_name' => 'Garage Owner',
        'admin_email' => 'owner@speedy.test',
        'admin_password' => 'Password-123!',
        'admin_password_confirmation' => 'Password-123!',
    ])->assertSessionHasNoErrors();

    $vendor = Vendor::query()->where('name', 'Speedy Garage')->sole();

    inVendor($vendor, function (): void {
        $type = ServiceType::query()->sole();

        expect(VendorRole::query()->count())->toBe(0)
            ->and($type->name)->toBe('Vehicle service')
            ->and($type->item_identifier_label)->toBe('Plate number');
    });
});
