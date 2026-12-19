<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Customer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Customer\BroadcastingAuthRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Broadcast;

/**
 * The Pusher-protocol auth endpoint for the mobile app's WebSocket client.
 *
 * Authorization is the channel definitions in `routes/channels.php`: a customer
 * may subscribe to `private-customer.{uuid}` only when `{uuid}` is their own, and
 * every other channel name is refused with 403.
 */
final class BroadcastingController extends Controller
{
    /**
     * Sign a private channel subscription for the signed-in customer.
     */
    public function auth(BroadcastingAuthRequest $request): JsonResponse
    {
        /** @var array<string, mixed> $payload */
        $payload = Broadcast::auth($request);

        return response()->json($payload);
    }
}
