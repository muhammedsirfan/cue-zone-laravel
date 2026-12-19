<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Models\Subscription;
use App\Support\Billing\Gateways\GatewayPayment;
use Illuminate\Http\Request;

/**
 * An online payment provider for the monthly plan charge. The vendor is sent to
 * the provider's checkout and comes back to a return URL, where the payment is
 * verified with the provider before anything is recorded. Manual "Mark as paid"
 * stays available whatever driver is set (`config/project/billing.php`).
 */
interface PaymentGateway
{
    /** Whether vendors are offered "Pay now" at all. */
    public function enabled(): bool;

    /** Where to send the vendor to pay `$amount` for one month; `$reference` is ours and comes back on return. */
    public function checkoutUrl(Subscription $subscription, string $amount, string $reference, string $returnUrl): string;

    /** The verified payment the provider returned with, or null when it was not paid or cannot be trusted. */
    public function verify(Request $request): ?GatewayPayment;
}
