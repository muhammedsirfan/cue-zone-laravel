<?php

declare(strict_types=1);

namespace App\Http\Controllers\Vendor;

use App\Contracts\PaymentGateway;
use App\Enums\PaymentMethod;
use App\Helpers\Toast;
use App\Http\Controllers\Controller;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Support\Billing\Billing;
use App\Support\Billing\BillingPresenter;
use App\Support\Billing\Gateways\GatewayPayment;
use App\Support\Tenancy\VendorContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/** "My subscription" for the Vendor Admin (SRS FR-VN-6): read-only in Phase 1. */
final class SubscriptionController extends Controller
{
    public function show(VendorContext $context, PaymentGateway $gateway): Response
    {
        $vendor = $context->vendor();
        abort_if(! $vendor instanceof \App\Models\Vendor, 404);

        $vendor->load('subscription.plan', 'subscription.offer');

        return Inertia::render('vendor/subscription/index', [
            'status' => $vendor->status->value,
            'status_label' => $vendor->status->label(),
            'subscription' => $vendor->subscription ? BillingPresenter::subscription($vendor->subscription) : null,
            'payments' => $vendor->payments()->latest('paid_on')->latest('id')->get()
                ->map(fn (SubscriptionPayment $payment): array => BillingPresenter::payment($payment)),
            'usage' => BillingPresenter::usage(),
            'consumption' => \App\Support\Billing\UsageSummary::forVendor($vendor),
            'plans' => \App\Models\Plan::query()->where('status', 1)
                ->where('currency', $vendor->subscription?->currency ?? $vendor->currency)
                ->orderBy('monthly_price')->get()->map(fn ($plan) => [
                    'uuid' => $plan->uuid,
                    'name' => $plan->name,
                    'current' => $vendor->subscription?->plan_id === $plan->id,
                    'price' => $plan->currency.' '.($plan->staff_bands[0]['price'] ?? $plan->monthly_price),
                    'limit' => $plan->max_users,
                    'features' => collect(\App\Enums\PlanFeature::cases())->filter(fn ($feature) => $plan->hasFeature($feature))
                        ->map(fn ($feature) => $feature->label())->values(),
                ]),
            'howToPay' => config('project.billing.how_to_pay'),
            'canPayOnline' => $gateway->enabled() && $vendor->subscription !== null,
        ]);
    }

    /** Send the Vendor Admin to the provider to pay one month. */
    public function pay(VendorContext $context, PaymentGateway $gateway): SymfonyResponse
    {
        $subscription = $context->vendor()?->subscription;
        abort_unless($gateway->enabled() && $subscription instanceof Subscription, 404);

        $reference = 'QZP-'.Str::upper(Str::random(16));

        return Inertia::location($gateway->checkoutUrl($subscription, (string) $subscription->monthly_amount, $reference, route('vendor.subscription.return')));
    }

    /**
     * Back from the provider. Recorded once per reference, so a reloaded return
     * page cannot pay a second month.
     */
    public function paid(Request $request, VendorContext $context, PaymentGateway $gateway): RedirectResponse
    {
        $subscription = $context->vendor()?->subscription;
        abort_unless($subscription instanceof Subscription, 404);

        $payment = $gateway->verify($request);

        if (! $payment instanceof GatewayPayment) {
            Toast::error('The payment was not completed. Nothing was charged to your plan.');

            return to_route('vendor.subscription');
        }

        Cache::lock('gateway-payment:'.$payment->reference, 10)->block(5, function () use ($subscription, $payment, $request): void {
            if (SubscriptionPayment::query()->where('reference', $payment->reference)->exists()) {
                return;
            }

            Billing::markPaid($subscription, [
                'amount' => $payment->amount,
                'paid_on' => now()->toDateString(),
                'method' => PaymentMethod::Gateway->value,
                'reference' => $payment->reference,
                'notes' => 'Paid online',
            ], $request->user());
        });

        Toast::success('Payment received. Thank you!');

        return to_route('vendor.subscription');
    }

    public function receipt(VendorContext $context, SubscriptionPayment $payment): Response
    {
        abort_unless($payment->vendor_id === $context->id(), 404);

        return Inertia::render('billing/receipt', BillingPresenter::receipt($payment->load(['vendor', 'subscription.plan', 'recorder'])));
    }
}
