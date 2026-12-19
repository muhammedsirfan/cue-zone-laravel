<?php

declare(strict_types=1);

use App\Enums\VendorStatus;
use App\Models\User;
use App\Models\Vendor;
use Inertia\Testing\AssertableInertia;

it('sends a Vendor Admin to their vendor dashboard after signing in', function (): void {
    $admin = User::factory()->vendorAdmin()->create();

    $this->post(route('login.store'), ['email' => $admin->email, 'password' => 'password'])
        ->assertRedirect(route('vendor.dashboard', absolute: false));

    $this->assertAuthenticatedAs($admin);
});

it('shows the Vendor Admin their own vendor', function (): void {
    $vendor = Vendor::factory()->create(['name' => 'Al Noor Mobile Repair']);
    $admin = User::factory()->vendorAdmin($vendor)->create();

    $this->actingAs($admin)
        ->get(route('vendor.dashboard'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('vendor/dashboard/index')
            ->where('vendor.name', 'Al Noor Mobile Repair')
            ->where('vendor.status', 'Active'));
});

it('keeps a Vendor Admin out of the Super Admin panel', function (): void {
    $this->actingAs(User::factory()->vendorAdmin()->create())
        ->get(route('admin.dashboard'))
        ->assertForbidden();
});

it('lets the Super Admin open the vendor panel without a vendor', function (): void {
    actingAsAdmin();

    $this->get(route('vendor.dashboard'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('vendor', null));
});

it('refuses sign-in to users of a suspended vendor', function (): void {
    $admin = User::factory()->vendorAdmin(Vendor::factory()->suspended()->create())->create();

    $this->post(route('login.store'), ['email' => $admin->email, 'password' => 'password']);

    $this->assertGuest();
});

it('ends a signed-in session as soon as the vendor is suspended', function (): void {
    $vendor = Vendor::factory()->create();
    $admin = User::factory()->vendorAdmin($vendor)->create();

    $this->actingAs($admin)->get(route('vendor.dashboard'))->assertOk();

    // actingAs() keeps this same User between requests, so suspend the vendor
    // it already loaded; a real request reads the user afresh.
    $admin->vendor->update(['status' => VendorStatus::Suspended]);

    $this->get(route('vendor.dashboard'))->assertRedirect(route('login'));
    $this->assertGuest();
});
