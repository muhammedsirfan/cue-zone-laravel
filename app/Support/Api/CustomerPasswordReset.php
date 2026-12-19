<?php

declare(strict_types=1);

namespace App\Support\Api;

use App\Models\Customer;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

/**
 * The customer password-reset flow, shared by the JSON API and the web page the
 * emailed link opens, so the two cannot drift.
 */
final readonly class CustomerPasswordReset
{
    /**
     * Mail a reset link if the address belongs to an active customer.
     *
     * Silent otherwise, and the caller cannot tell the difference: the work runs
     * after the response, so neither its body nor its timing differs for a real,
     * unknown, disabled or erased address.
     */
    public function sendLink(string $email): void
    {
        defer(static function () use ($email): void {
            $customer = Customer::query()->where('email', $email)->first();

            if ($customer instanceof Customer && $customer->isActive()) {
                Password::broker('customers')->sendResetLink(['email' => $customer->email]);
            }
        });
    }

    /**
     * @param  array<string, mixed>  $credentials  `token`, `email`, `password`, `password_confirmation`
     *
     * @throws ValidationException
     */
    public function reset(array $credentials): void
    {
        $status = Password::broker('customers')->reset(
            $credentials,
            function (Customer $customer, string $password): void {
                $customer->forceFill(['password' => $password])->save();

                // A reset is what someone does when they think the account is
                // compromised, so every sign-in dies with the old password.
                $customer->tokens()->delete();

                event(new PasswordReset($customer));
            },
        );

        if ($status !== Password::PasswordReset) {
            // An unknown address must be indistinguishable from a bad token, or
            // this endpoint enumerates the customers table.
            throw ValidationException::withMessages([
                'email' => [__($status === Password::INVALID_USER ? Password::INVALID_TOKEN : $status)],
            ]);
        }
    }
}
