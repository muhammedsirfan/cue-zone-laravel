<?php

declare(strict_types=1);

namespace Tests\Fixtures;

use App\Contracts\ResolvesCustomerSmsNumbers;
use App\Models\Customer;
use Illuminate\Database\Eloquent\Builder;

/** Stands in for a project that keeps customers' numbers somewhere: customer id => E.164 number. */
final class ArrayCustomerSmsNumbers implements ResolvesCustomerSmsNumbers
{
    /** @param  array<int, string>  $numbers */
    public function __construct(public array $numbers = []) {}

    public static function bind(): self
    {
        $resolver = new self;
        app()->instance(ResolvesCustomerSmsNumbers::class, $resolver);

        return $resolver;
    }

    public function give(Customer $customer, string $number): void
    {
        $this->numbers[$customer->id] = $number;
    }

    public function restrict(Builder $query): void
    {
        $query->whereIn('id', array_keys($this->numbers));
    }

    public function numberFor(Customer $customer): ?string
    {
        return $this->numbers[$customer->id] ?? null;
    }
}
