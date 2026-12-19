<?php

declare(strict_types=1);

namespace App\Support\Billing\Gateways;

/** A payment the provider confirmed: our reference and the amount actually paid. */
final readonly class GatewayPayment
{
    public function __construct(public string $reference, public string $amount) {}
}
