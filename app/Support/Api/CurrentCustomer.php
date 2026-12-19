<?php

declare(strict_types=1);

namespace App\Support\Api;

use App\Models\Customer;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;

/**
 * The authenticated customer of a request, typed.
 *
 * `Request::user()` returns a bare `Authenticatable`. Routes behind the
 * `customer` middleware always have a customer; this fails loudly, as a 401, on
 * the day someone mounts a controller without that middleware.
 */
final class CurrentCustomer
{
    public static function of(Request $request): Customer
    {
        $customer = $request->user();

        if (! $customer instanceof Customer) {
            throw new AuthenticationException;
        }

        return $customer;
    }
}
