<?php

declare(strict_types=1);

namespace App\Notifications;

/**
 * The reset email for a customer. Identical to the staff one except for the
 * link, which opens the customer web page instead of the staff one.
 */
final class CustomerResetPassword extends ResetPassword
{
    protected function broker(): string
    {
        return 'customers';
    }

    protected function routeName(): string
    {
        return 'customer.password.reset';
    }
}
