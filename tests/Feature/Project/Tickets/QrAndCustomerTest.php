<?php

declare(strict_types=1);

use App\Enums\ProjectRole;
use App\Enums\TicketStatus;
use App\Enums\VendorStatus;
use App\Http\Controllers\QrController;
use App\Http\Controllers\Vendor\TemplateController;
use App\Models\Industry;
use App\Models\Plan;
use App\Models\ServiceDevice;
use App\Models\ServiceTemplate;
use App\Models\Ticket;
use App\Models\Vendor;
use App\Models\VendorRole;
use App\Support\Tickets\TicketWorkflow;
use Database\Seeders\DemoVendorSetupSeeder;
use Database\Seeders\PermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(PermissionsSeeder::class);
    $this->vendor = Vendor::factory()->create();
    $this->seed(DemoVendorSetupSeeder::class);
    $this->admin = vendorUser($this->vendor, ProjectRole::VendorAdmin);
    $template = inVendor($this->vendor, fn () => ServiceTemplate::query()->firstOrFail());

    $this->actingAs($this->admin)->post(route('vendor.tickets.store'), intake($template));
    $this->ticket = inVendor($this->vendor, fn () => Ticket::query()->with('device')->sole());
    $this->device = $this->ticket->device;
    auth()->logout();
});

it('shows the QR on the ticket and prints the sticker and job card', function (): void {
    $this->actingAs($this->admin)->get(route('vendor.tickets.show', $this->ticket))
        ->assertInertia(fn (Assert $page): Assert => $page->where('ticket.device.qr.url', route('qr.show', $this->device->qr_token))
            ->where('ticket.device.qr.svg', fn (string $svg): bool => str_starts_with($svg, '<svg')));

    $this->get(route('vendor.devices.sticker', $this->device))
        ->assertInertia(fn (Assert $page): Assert => $page->component('print/device-sticker')->where('device.code', $this->device->code));

    $this->get(route('vendor.tickets.job-card', $this->ticket))
        ->assertInertia(fn (Assert $page): Assert => $page->component('print/job-card')
            ->where('ticket.number', $this->ticket->number)
            ->where('ticket.visit_details', fn ($rows): bool => collect($rows)->doesntContain('label', 'Device password')));
});

it('sends shop staff who scan the sticker to the device history', function (): void {
    $this->actingAs($this->admin)->get(route('qr.show', $this->device->qr_token))
        ->assertRedirect(route('vendor.devices.show', $this->device));
});

it('asks a customer for the phone number before showing any status', function (): void {
    $this->get(route('qr.show', $this->device->qr_token))
        ->assertInertia(fn (Assert $page): Assert => $page->component('public/device-status')
            ->where('verified', false)
            ->where('visits', [])
            ->where('device.code', $this->device->code)
            ->missing('customer'));

    $this->post(route('qr.verify', $this->device->qr_token), ['phone' => '050 999 9999'])->assertSessionHasErrors('phone');

    $this->post(route('qr.verify', $this->device->qr_token), ['phone' => '050 123 4567'])->assertRedirect();

    $this->get(route('qr.show', $this->device->qr_token))
        ->assertInertia(fn (Assert $page): Assert => $page->where('verified', true)
            ->has('visits', 1)
            ->where('visits.0.number', $this->ticket->number)
            ->where('visits.0.status_label', 'Received'));
});

it('shows status updates but never internal notes, in Arabic when asked', function (): void {
    inVendor($this->vendor, function (): void {
        TicketWorkflow::note($this->ticket, 'Customer was rude', $this->admin);
        TicketWorkflow::move($this->ticket, TicketStatus::Diagnosed, $this->admin, ['diagnosis' => 'Bad panel', 'estimated_cost' => '300']);
    });

    $this->post(route('qr.verify', $this->device->qr_token), ['phone' => '+971501234567']);

    $this->get(route('qr.show', ['token' => $this->device->qr_token, 'lang' => 'ar']))
        ->assertInertia(fn (Assert $page): Assert => $page->where('locale', 'ar')
            ->where('visits.0.status_label', 'تم الفحص')
            ->where('visits.0.estimate', fn (string $estimate): bool => str_ends_with($estimate, '300.00'))
            ->has('visits.0.history', 1))
        ->assertDontSee('Customer was rude');
});

it('locks out repeated wrong phone numbers', function (): void {
    foreach (range(1, 5) as $attempt) {
        $this->post(route('qr.verify', $this->device->qr_token), ['phone' => '0500000000']);
    }

    $this->post(route('qr.verify', $this->device->qr_token), ['phone' => '050 123 4567'])
        ->assertSessionHasErrors(['phone' => 'Too many attempts. Try again in 15 minutes.']);
});

it('hides the stickers of a suspended shop and unknown tokens', function (): void {
    $this->get(route('qr.show', str_repeat('a', 40)))->assertNotFound();

    $this->vendor->update(['status' => VendorStatus::Suspended]);

    $this->get(route('qr.show', $this->device->qr_token))->assertNotFound();
});

it('matches the phone number with or without the country code', function (string $entered, bool $matches): void {
    expect(QrController::phoneMatches('+971501234567', $entered))->toBe($matches);
})->with([
    ['+971 50 123 4567', true],
    ['0501234567', true],
    ['501234567', true],
    ['1234567', true],
    ['234567', false],
    ['0509999999', false],
]);

it('splits comma-separated template options and drops stray commas', function (): void {
    expect(TemplateController::splitOptions("Display,\nCharger, Bag, Battery,\n\nBag"))->toBe(['Display', 'Charger', 'Bag', 'Battery']);
});

it('gives a newly onboarded vendor an industry template but no roles', function (): void {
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
        expect(VendorRole::query()->count())->toBe(0)
            ->and(ServiceTemplate::query()->sole()->name)->toBe('Vehicle service');
    });
});

it('keeps another vendor\'s device out of reach of the sticker page', function (): void {
    $other = Vendor::factory()->create();
    $otherAdmin = vendorUser($other, ProjectRole::VendorAdmin);

    $this->actingAs($otherAdmin)->get(route('vendor.devices.sticker', $this->device))->assertNotFound();
    $this->get(route('vendor.tickets.job-card', $this->ticket))->assertNotFound();

    expect(inVendor($this->vendor, fn () => ServiceDevice::query()->count()))->toBe(1);
});
