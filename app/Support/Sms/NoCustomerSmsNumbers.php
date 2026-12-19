<?php

declare(strict_types=1);

namespace App\Support\Sms;

use App\Contracts\ResolvesCustomerSmsNumbers;
use App\Models\Customer;
use Illuminate\Database\Eloquent\Builder;

/** The default: customers have no number, so an SMS campaign reaches nobody. */
final class NoCustomerSmsNumbers implements ResolvesCustomerSmsNumbers
{
    public function restrict(Builder $query): void
    {
        $query->whereRaw('1 = 0');
    }

    public function numberFor(Customer $customer): ?string
    {
        return null;
    }
}
