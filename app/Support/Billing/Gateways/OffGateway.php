<?php

declare(strict_types=1);

namespace App\Support\Billing\Gateways;

use App\Contracts\PaymentGateway;
use App\Models\Subscription;
use Illuminate\Http\Request;
use LogicException;

/** No online payments: vendors pay outside the platform and the Super Admin marks them paid. */
final class OffGateway implements PaymentGateway
{
    public function enabled(): bool
    {
        return false;
    }

    public function checkoutUrl(Subscription $subscription, string $amount, string $reference, string $returnUrl): string
    {
        throw new LogicException('Online payments are switched off.');
    }

    public function verify(Request $request): ?GatewayPayment
    {
        return null;
    }
}
