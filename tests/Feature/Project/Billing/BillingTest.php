<?php

declare(strict_types=1);

use App\Enums\VendorStatus;
use App\Models\Offer;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Vendor;
use App\Notifications\SubscriptionAlert;
use App\Support\Billing\Billing;
use Database\Seeders\PermissionsSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    Carbon::setTestNow('2027-01-10 09:00:00');
    $this->seed(PermissionsSeeder::class);
});

function onboardingPayload(Plan $plan, array $overrides = []): array
{
    return [
        'name' => 'ABC Laptop Care',
        'industry_id' => null,
        'contact_name' => 'Ravi',
        'email' => 'billing@abc.test',
        'phone' => '+971500000000',
        'address' => 'Dubai',
        'country_code' => 'AE',
        'currency' => 'AED',
        'timezone' => 'Asia/Dubai',
        'plan_id' => $plan->uuid,
        'offer_id' => null,
        'starts_on' => '2027-01-10',
        'grace_days' => 7,
        'admin_name' => 'Ravi Admin',
        'admin_email' => 'ravi@abc.test',
        'admin_password' => 'Str0ng!Passw0rd#2027',
        'first_payment' => false,
        'payment_method' => null,
        'payment_reference' => null,
        ...$overrides,
    ];
}

it('onboards a vendor with its subscription and Vendor Admin', function (): void {
    actingAsAdmin();
    $plan = Plan::factory()->create(['monthly_price' => '300.00']);
    $offer = Offer::factory()->for($plan)->create(['value' => '10.00']);

    $this->post(route('admin.vendors.store'), onboardingPayload($plan, ['offer_id' => $offer->uuid, 'first_payment' => true, 'payment_method' => 'cash']))
        ->assertRedirect();

    $vendor = Vendor::query()->where('name', 'ABC Laptop Care')->firstOrFail();
    $subscription = $vendor->subscription;

    expect($subscription->monthly_amount)->toBe('270.00')
        ->and($subscription->renews_on->toDateString())->toBe('2027-02-10')
        ->and($vendor->status)->toBe(VendorStatus::Active)
        ->and($vendor->payments()->count())->toBe(1)
        ->and(User::query()->where('email', 'ravi@abc.test')->firstOrFail()->vendor_id)->toBe($vendor->id);
});

it('starts a trial plan in trial with the first charge due after it', function (): void {
    actingAsAdmin();
    $plan = Plan::factory()->withTrial(14)->create();

    $this->post(route('admin.vendors.store'), onboardingPayload($plan))->assertRedirect();

    $vendor = Vendor::query()->where('name', 'ABC Laptop Care')->firstOrFail();

    expect($vendor->status)->toBe(VendorStatus::Trial)
        ->and($vendor->subscription->renews_on->toDateString())->toBe('2027-01-24');
});

it('refuses an offer that belongs to another plan', function (): void {
    actingAsAdmin();
    $plan = Plan::factory()->create();
    $otherOffer = Offer::factory()->create();

    $this->post(route('admin.vendors.store'), onboardingPayload($plan, ['offer_id' => $otherOffer->uuid]))
        ->assertSessionHasErrors('offer_id');
});

it('works out the billing status from the due date', function (string $renewsOn, VendorStatus $expected): void {
    $subscription = Subscription::factory()->make(['renews_on' => $renewsOn, 'grace_days' => 7, 'trial_ends_on' => null]);

    expect(Billing::statusFor($subscription, Carbon::today()))->toBe($expected);
})->with([
    'more than a week away' => ['2027-01-20', VendorStatus::Active],
    'within a week' => ['2027-01-15', VendorStatus::DueSoon],
    'due today' => ['2027-01-10', VendorStatus::DueSoon],
    'inside the grace period' => ['2027-01-05', VendorStatus::Overdue],
    'grace period over' => ['2027-01-02', VendorStatus::Suspended],
]);

it('marks a payment, moves the due date a month and lifts a non-payment suspension', function (): void {
    actingAsAdmin();
    $subscription = Subscription::factory()->create(['renews_on' => '2027-01-01']);
    $vendor = $subscription->vendor;
    Billing::refresh($vendor->load('subscription'), Carbon::today(), notify: false);
    expect($vendor->refresh()->status)->toBe(VendorStatus::Suspended);

    $this->post(route('admin.vendors.payments.store', $vendor), [
        'amount' => '249.00',
        'paid_on' => '2027-01-10',
        'method' => 'bank_transfer',
        'reference' => 'TRX-1',
    ])->assertRedirect(route('admin.vendors.show', $vendor));

    $payment = $vendor->payments()->sole();

    expect($subscription->refresh()->renews_on->toDateString())->toBe('2027-02-01')
        ->and($payment->period_from->toDateString())->toBe('2027-01-01')
        ->and($payment->period_to->toDateString())->toBe('2027-01-31')
        ->and($payment->receipt_number)->toStartWith('QZ-2027-')
        ->and($vendor->refresh()->status)->toBe(VendorStatus::Active)
        ->and($vendor->suspended_reason)->toBeNull();
});

it('sends each reminder once and leaves a manual suspension alone', function (): void {
    Notification::fake();
    $vendorAdmin = User::factory()->vendorAdmin()->create();
    Subscription::factory()->for($vendorAdmin->vendor)->create(['renews_on' => '2027-01-13']);
    $manual = Subscription::factory()->create(['renews_on' => '2027-03-01']);
    Billing::suspend($manual->vendor);

    $this->artisan('vendors:check-subscriptions')->assertSuccessful();
    $this->artisan('vendors:check-subscriptions')->assertSuccessful();

    Notification::assertSentToTimes($vendorAdmin, SubscriptionAlert::class, 1);
    expect($vendorAdmin->vendor->refresh()->status)->toBe(VendorStatus::DueSoon)
        ->and($manual->vendor->refresh()->status)->toBe(VendorStatus::Suspended);
});

it('keeps vendor users out of the Super Admin billing pages', function (): void {
    $vendorAdmin = User::factory()->vendorAdmin()->create();

    $this->actingAs($vendorAdmin)->get(route('admin.vendors.index'))->assertForbidden();
    $this->actingAs($vendorAdmin)->get(route('admin.plans.index'))->assertForbidden();
});

it('shows the Vendor Admin their own subscription and only their own receipts', function (): void {
    $vendorAdmin = User::factory()->vendorAdmin()->create();
    $subscription = Subscription::factory()->for($vendorAdmin->vendor)->create();
    Billing::markPaid($subscription, ['amount' => '249.00', 'paid_on' => '2027-01-10', 'method' => 'cash', 'reference' => null, 'notes' => null], null);
    $otherPayment = Billing::markPaid(Subscription::factory()->create(), ['amount' => '249.00', 'paid_on' => '2027-01-10', 'method' => 'cash', 'reference' => null, 'notes' => null], null);

    $this->actingAs($vendorAdmin)->get(route('vendor.subscription'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('vendor/subscription/index')
            ->where('subscription.monthly_amount', '249.00')
            ->has('payments', 1));

    $this->actingAs($vendorAdmin)->get(route('vendor.subscription.receipt', $otherPayment))->assertNotFound();
});
