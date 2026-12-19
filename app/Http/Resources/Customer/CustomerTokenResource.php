<?php

declare(strict_types=1);

namespace App\Http\Resources\Customer;

use App\Support\Api\CurrentCustomer;
use App\Support\Api\OpaqueTokenId;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * One of the caller's own sign-ins. The `id` is opaque (see {@see OpaqueTokenId})
 * and the token value or hash is never present.
 */
final class CustomerTokenResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var PersonalAccessToken $token */
        $token = $this->resource;
        $current = CurrentCustomer::of($request)->currentAccessToken();

        return [
            'id' => OpaqueTokenId::for($token),
            'name' => $token->name,
            'last_used_at' => $token->last_used_at?->toIso8601String(),
            'expires_at' => $token->expires_at?->toIso8601String(),
            'created_at' => $token->created_at?->toIso8601String(),
            'current' => $this->isCurrent($token, $current),
        ];
    }

    /** A method with a `bool` return keeps the OpenAPI type boolean, which an inline `&&` would not. */
    private function isCurrent(PersonalAccessToken $token, mixed $current): bool
    {
        return $current instanceof PersonalAccessToken && $current->is($token);
    }
}
