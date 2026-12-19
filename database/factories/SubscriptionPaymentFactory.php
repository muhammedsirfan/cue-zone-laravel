<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\PaymentMethod;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<SubscriptionPayment>
 */
final class SubscriptionPaymentFactory extends Factory
{
    /** @return array<model-property<SubscriptionPayment>, mixed> */
    public function definition(): array
    {
        return [
            'subscription_id' => Subscription::factory(),
            'vendor_id' => fn (array $attributes): int => Subscription::query()->findOrFail($attributes['subscription_id'])->vendor_id,
            'receipt_number' => 'QZ-'.Str::upper(Str::random(10)),
            'amount' => '249.00',
            'currency' => 'AED',
            'paid_on' => now()->toDateString(),
            'method' => PaymentMethod::BankTransfer,
            'period_from' => now()->toDateString(),
            'period_to' => now()->addMonth()->subDay()->toDateString(),
        ];
    }
}
