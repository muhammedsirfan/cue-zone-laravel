<?php

declare(strict_types=1);

namespace App\Support\Billing\Gateways;

use App\Contracts\PaymentGateway;
use App\Models\Subscription;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

/**
 * Pays at once, for local testing of the whole flow: the "checkout" is a
 * signed return URL, so a hand-edited amount or reference fails verification.
 * Refused in production by the service provider.
 */
final class FakeGateway implements PaymentGateway
{
    public function enabled(): bool
    {
        return true;
    }

    public function checkoutUrl(Subscription $subscription, string $amount, string $reference, string $returnUrl): string
    {
        return URL::temporarySignedRoute('vendor.subscription.return', now()->addMinutes(30), ['reference' => $reference, 'amount' => $amount]);
    }

    public function verify(Request $request): ?GatewayPayment
    {
        if (! $request->hasValidSignature() || ! is_string($request->query('reference')) || ! is_numeric($request->query('amount'))) {
            return null;
        }

        return new GatewayPayment($request->query('reference'), (string) $request->query('amount'));
    }
}
