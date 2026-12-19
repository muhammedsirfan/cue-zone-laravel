<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Models\Customer;
use Illuminate\Database\Eloquent\Builder;

/**
 * Where a customer's phone number lives is the project's decision: the
 * foundation's `customers` table has no phone column. A project binds its own
 * implementation in a service provider; the default reaches nobody.
 */
interface ResolvesCustomerSmsNumbers
{
    /**
     * Narrow a customer query to those with a verified number SMS can reach.
     *
     * @param  Builder<Customer>  $query
     */
    public function restrict(Builder $query): void;

    /** The customer's verified number in E.164 form, or null when they have none. */
    public function numberFor(Customer $customer): ?string;
}
