<?php

declare(strict_types=1);

namespace App\Support\Billing;

use App\Models\Offer;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Validation\ValidationException;

final class StaffPricing
{
    public static function amount(Plan $plan, ?Offer $offer, int $users): string
    {
        if (! $plan->staff_bands) {
            return Billing::priceFor($plan, $offer);
        }
        foreach ($plan->staff_bands as $band) {
            if ($users <= $band['through']) {
                return $offer ? $offer->discount_type->apply($band['price'], (string) $offer->value) : $band['price'];
            }
        }

        throw ValidationException::withMessages(['email' => 'No price band covers this many active users. Ask the platform administrator to upgrade the plan.']);
    }

    public static function lock(int $vendorId): ?Subscription
    {
        return Subscription::query()->where('vendor_id', $vendorId)->lockForUpdate()->first();
    }

    public static function refresh(?Subscription $subscription): void
    {
        if (! $subscription?->plan?->staff_bands) {
            return;
        }
        $active = User::query()->where('vendor_id', $subscription->vendor_id)->where('status', 1)->count();
        $subscription->update([
            'monthly_amount' => self::amount($subscription->plan, $subscription->offer, $active),
        ]);
    }
}
