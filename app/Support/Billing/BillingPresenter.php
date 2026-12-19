<?php

declare(strict_types=1);

namespace App\Support\Billing;

use App\Enums\PaymentMethod;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use Illuminate\Support\Facades\Date;

/** The billing shapes the Super Admin and Vendor Admin pages share. */
final class BillingPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function subscription(Subscription $subscription): array
    {
        $today = Date::today();

        return [
            'plan' => $subscription->plan->name,
            'offer' => $subscription->offer?->name,
            'monthly_amount' => (string) $subscription->monthly_amount,
            'currency' => $subscription->currency,
            'starts_on' => $subscription->starts_on->toDateString(),
            'trial_ends_on' => $subscription->trial_ends_on?->toDateString(),
            'in_trial' => $subscription->isInTrial($today),
            'renews_on' => $subscription->renews_on->toDateString(),
            // The last day already paid for (or covered by the trial); null before the first payment.
            'covered_until' => $subscription->renews_on->gt($subscription->starts_on) ? $subscription->renews_on->copy()->subDay()->toDateString() : null,
            'grace_days' => $subscription->grace_days,
            'grace_ends_on' => $subscription->graceEndsOn()->toDateString(),
            'max_users' => $subscription->plan->max_users,
            'max_roles' => $subscription->plan->max_roles,
            'features' => $subscription->plan->features ?? [],
        ];
    }

    /**
     * Users and roles used against the plan's limits, for the vendor in context.
     *
     * @return array{users: array{used: int, max: ?int}, roles: array{used: int, max: ?int}}
     */
    public static function usage(): array
    {
        return ['users' => PlanLimits::users(), 'roles' => PlanLimits::roles()];
    }

    /**
     * @return array<string, mixed>
     */
    public static function payment(SubscriptionPayment $payment): array
    {
        return [
            'uuid' => $payment->uuid,
            'receipt_number' => $payment->receipt_number,
            'amount' => (string) $payment->amount,
            'currency' => $payment->currency,
            'paid_on' => $payment->paid_on->toDateString(),
            'method' => $payment->method->label(),
            'reference' => $payment->reference,
            'period_from' => $payment->period_from->toDateString(),
            'period_to' => $payment->period_to->toDateString(),
            'recorded_by' => $payment->recorder?->name,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function receipt(SubscriptionPayment $payment): array
    {
        return [
            'payment' => [...self::payment($payment), 'notes' => $payment->notes],
            'vendor' => [
                'name' => $payment->vendor->name,
                'contact_name' => $payment->vendor->contact_name,
                'email' => $payment->vendor->email,
                'phone' => $payment->vendor->phone,
                'address' => $payment->vendor->address,
            ],
            'plan' => $payment->subscription->plan->name,
            'issuer' => config('app.name'),
        ];
    }

    /**
     * @return list<array{label: string, value: string}>
     */
    public static function manualMethods(): array
    {
        return array_map(fn (PaymentMethod $method): array => ['label' => $method->label(), 'value' => $method->value], PaymentMethod::manual());
    }
}
