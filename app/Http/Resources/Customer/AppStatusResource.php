<?php

declare(strict_types=1);

namespace App\Http\Resources\Customer;

use App\Support\Api\AppStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use stdClass;

/**
 * @mixin AppStatus
 */
final class AppStatusResource extends JsonResource
{
    /**
     * @return array{
     *     maintenance: array{active: bool, message: string|null},
     *     platforms: array<string, array<string, string|null>>,
     *     features: array<string, bool>
     * }
     */
    public function toArray(Request $request): array
    {
        /** @var AppStatus $status */
        $status = $this->resource;

        return $status->toArray();
    }

    /**
     * An empty PHP array encodes as `[]`, but the client models `platforms`
     * and `features` as maps. Done on the response so the documented shape
     * stays a map too.
     */
    public function withResponse(Request $request, JsonResponse $response): void
    {
        $body = $response->getData(true);

        foreach (['platforms', 'features'] as $key) {
            if (isset($body['data'][$key]) && $body['data'][$key] === []) {
                $body['data'][$key] = new stdClass;
            }
        }

        $response->setData($body);
    }
}
