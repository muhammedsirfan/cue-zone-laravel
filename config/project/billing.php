<?php

declare(strict_types=1);

return [
    /*
     * Online payment of the monthly charge: `off` (pay outside the platform,
     * Super Admin marks it paid) or `fake` (pays instantly; local testing only).
     * A real provider is one more PaymentGateway driver.
     */
    'gateway' => env('PAYMENT_GATEWAY', 'off'),

    /*
     * Shown to the Vendor Admin on "My subscription" until the payment gateway
     * arrives: how to pay the monthly charge outside the platform.
     */
    'how_to_pay' => env('BILLING_HOW_TO_PAY', 'Pay by bank transfer or at our office, then send the reference to your QUE ZONE account manager. Your payment is recorded within one working day.'),
];
