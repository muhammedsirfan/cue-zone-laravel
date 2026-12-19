<?php

declare(strict_types=1);

use App\Contracts\PaymentGateway;
use App\Enums\FoundationPanel;
use App\Enums\FoundationRole;
use App\Enums\PaymentMethod;
use App\Enums\ProjectRole;
use App\Mail\OneTimeCodeMail;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\User;
use App\Models\Vendor;
use App\Support\Billing\Gateways\FakeGateway;
use Database\Seeders\PermissionsSeeder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(PermissionsSeeder::class);
});

it('asks a Super Admin for a mailed code after the password', function (): void {
    Mail::fake();
    config(['project.security.admin_sign_in_code' => true, 'captcha.otp' => false]);
    $admin = User::factory()->create();
    $admin->assignRole(makePanelRole(FoundationRole::Admin->value, FoundationPanel::Admin, true));

    $this->post(route('login.store'), ['email' => $admin->email, 'password' => 'password'])
        ->assertRedirect(route('sign-in-code.show'));
    $this->assertGuest();

    $this->post(route('sign-in-code.store'), ['code' => mailedCode()])->assertRedirect();
    $this->assertAuthenticatedAs($admin);
    Mail::assertSent(OneTimeCodeMail::class);
});

it('still signs a vendor user in with the password alone', function (): void {
    config(['project.security.admin_sign_in_code' => true]);
    $vendorAdmin = vendorUser(Vendor::factory()->create(), ProjectRole::VendorAdmin);

    $this->post(route('login.store'), ['email' => $vendorAdmin->email, 'password' => 'password'])->assertRedirect(route('vendor.dashboard'));
    $this->assertAuthenticatedAs($vendorAdmin);
});

describe('online payment', function (): void {
    beforeEach(function (): void {
        $this->vendor = Vendor::factory()->create();
        $this->subscription = Subscription::factory()->for($this->vendor)->create(['monthly_amount' => '249.00', 'renews_on' => now()->addDays(3)->toDateString()]);
        $this->admin = vendorUser($this->vendor, ProjectRole::VendorAdmin);
        $this->actingAs($this->admin);
    });

    it('offers no online payment while the gateway is off', function (): void {
        $this->get(route('vendor.subscription'))->assertInertia(fn (Assert $page): Assert => $page->where('canPayOnline', false));
        $this->post(route('vendor.subscription.pay'))->assertNotFound();
    });

    it('records one month when the provider confirms the payment, once per reference', function (): void {
        app()->instance(PaymentGateway::class, new FakeGateway);
        $renewsOn = $this->subscription->renews_on->copy();

        $this->get(route('vendor.subscription'))->assertInertia(fn (Assert $page): Assert => $page->where('canPayOnline', true));

        $checkout = $this->post(route('vendor.subscription.pay'), [], ['X-Inertia' => 'true'])->assertStatus(409)->headers->get('X-Inertia-Location');

        $this->get($checkout)->assertRedirect(route('vendor.subscription'));
        $this->get($checkout)->assertRedirect(route('vendor.subscription'));

        $payment = SubscriptionPayment::query()->sole();
        expect($payment->method)->toBe(PaymentMethod::Gateway)
            ->and((string) $payment->amount)->toBe('249.00')
            ->and($payment->reference)->toStartWith('QZP-')
            ->and($this->subscription->fresh()->renews_on->toDateString())->toBe($renewsOn->addMonthNoOverflow()->toDateString());
    });

    it('records nothing for a tampered return', function (): void {
        app()->instance(PaymentGateway::class, new FakeGateway);
        $signed = URL::temporarySignedRoute('vendor.subscription.return', now()->addMinutes(5), ['reference' => 'QZP-X', 'amount' => '249.00']);

        $this->get(str_replace('amount=249.00', 'amount=1.00', $signed))->assertRedirect(route('vendor.subscription'));

        expect(SubscriptionPayment::query()->count())->toBe(0);
    });
});
