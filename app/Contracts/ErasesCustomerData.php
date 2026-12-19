<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Models\Customer;

/**
 * A table that holds personal data about a customer, so the customer eraser can
 * account for it.
 *
 * Registered in `config/project/mobile.php` under `erasers`, which
 * {@see \App\Support\ProjectConfig} folds into `mobile.erasers`: a project adds
 * its own tables without editing a foundation file. The staff registry
 * ({@see \App\Support\Privacy\PersonalDataRegistry}) is not reused because its
 * sources are written against the `users` table.
 */
interface ErasesCustomerData
{
    public static function customerDataLabel(): string;

    /** How many rows erasure would remove, without removing them. */
    public static function countCustomerData(Customer $customer): int;

    /**
     * Remove everything this source holds about the customer.
     *
     * MUST be idempotent: a second run does nothing and returns 0.
     *
     * @return int Rows affected, for the erasure receipt.
     */
    public static function eraseCustomerData(Customer $customer): int;
}
