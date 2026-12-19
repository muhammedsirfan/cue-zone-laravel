<?php

declare(strict_types=1);

namespace App\Http\Resources\Customer;

use App\Models\ApiUpload;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A staged file, as the mobile app sees it. The storage path and row id stay on the server.
 *
 * @mixin ApiUpload
 */
final class UploadResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'upload_token' => $this->uuid,
            'filename' => $this->original_name,
            'mime' => $this->mime,
            'size' => $this->size,
            'expires_at' => $this->expires_at->toIso8601String(),
        ];
    }
}
