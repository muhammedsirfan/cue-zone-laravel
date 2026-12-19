<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\UserDevice;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A registered push device, as the public API presents it.
 *
 * @mixin UserDevice
 */
final class DeviceResource extends JsonResource
{
    /**
     * The route key is the uuid, never the numeric id, and the FCM token is
     * never echoed back — it is a credential the client already holds.
     *
     * @return array<string, mixed>
     */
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
