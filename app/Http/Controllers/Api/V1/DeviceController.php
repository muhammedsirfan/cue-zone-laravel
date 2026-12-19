<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\RegisterDeviceRequest;
use App\Http\Resources\DeviceResource;
use App\Models\UserDevice;
use App\Support\Notifications\TopicSubscriber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Device registry for token-authenticated clients (mobile, third party).
 *
 * The worked example of the public-API shape: versioned URI, `auth:sanctum`
 * bearer token, and an {@see DeviceResource} rather than a hand-built array.
 * Registration logic itself is NOT duplicated — it lives in
 * {@see UserDevice::register()} and {@see TopicSubscriber}, exactly as the
 * browser's own `internal/devices` endpoints use it.
 *
 * No GateHelper check: registering your own device is an ownership concern, not
 * a capability, and every query is scoped to the authenticated user.
 */
final class DeviceController extends Controller
{
    /**
     * Register a device, or refresh a known one. Repeated calls with the same
     * `device_id` update a single row.
     */
    public function store(RegisterDeviceRequest $request, TopicSubscriber $topics): JsonResponse
    {
        $validated = $request->validated();

        $existing = UserDevice::query()
            ->where('user_id', $request->user()->id)
            ->where('device_id', $validated['device_id'])
            ->first();

        $device = UserDevice::register($request->user(), [
            ...$validated,
            'ip_address' => $request->ip(),
        ]);

        // Topics come from the owner's preferences, never from the payload.
        $topics->syncDevice($device, $request->user(), $existing?->token);

        return DeviceResource::make($device)
            ->response()
            ->setStatusCode($device->wasRecentlyCreated ? 201 : 200);
    }

    public function index(Request $request): JsonResponse
    {
        $devices = UserDevice::query()
            ->where('user_id', $request->user()->id)
            ->latest('last_used_at')
            ->get();

        return DeviceResource::collection($devices)->response();
    }
}
