<?php

declare(strict_types=1);

namespace App\Http\Resources\Customer;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A human-readable acknowledgement inside the usual `{data}` envelope.
 *
 * Constructed with the message string.
 */
final class MessageResource extends JsonResource
{
    /** @return array{message: string} */
    public function toArray(Request $request): array
    {
        return ['message' => (string) $this->resource];
    }
}
