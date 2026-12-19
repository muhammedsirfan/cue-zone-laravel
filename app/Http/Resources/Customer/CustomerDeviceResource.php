<?php

declare(strict_types=1);

namespace App\Http\Resources\Customer;

use App\Models\CustomerDevice;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A registered install, as the mobile API presents it. The FCM token is a
 * credential the client already holds, so it is never echoed back.
 *
 * @mixin CustomerDevice
 */
final class CustomerDeviceResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'device_id' => $this->device_id,
            'platform' => $this->platform,
            'last_used_at' => $this->last_used_at?->toIso8601String(),
        ];
    }
}
