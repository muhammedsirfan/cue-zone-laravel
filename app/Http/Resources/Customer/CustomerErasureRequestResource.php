<?php

declare(strict_types=1);

namespace App\Http\Resources\Customer;

use App\Models\CustomerErasureRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CustomerErasureRequest
 */
final class CustomerErasureRequestResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'status' => $this->status,
            'requested_at' => $this->requested_at->toIso8601String(),
        ];
    }
}
