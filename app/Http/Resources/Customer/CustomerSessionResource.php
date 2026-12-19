<?php

declare(strict_types=1);

namespace App\Http\Resources\Customer;

use App\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * What login and registration hand back: the plain token (shown exactly once)
 * and the customer it belongs to.
 *
 * Constructed with `['token' => string, 'customer' => Customer]`.
 */
final class CustomerSessionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var array{token: string, customer: Customer} $session */
        $session = $this->resource;

        return [
            'token' => $session['token'],
            'customer' => CustomerResource::make($session['customer']),
        ];
    }
}
