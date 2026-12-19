<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\RegisterDeviceRequest;
use App\Models\UserDevice;
use App\Support\Notifications\TopicSubscriber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Device registry for push notifications. Transport-agnostic: JSON only, with no
 * Toast, redirect or Inertia coupling, so native clients can reuse these actions.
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

        // Topics come from the owner's preferences, never from the payload, and
        // a rotated token starts subscribed to nothing.
        $topics->syncDevice($device, $request->user(), $existing?->token);

        return response()->json([
            'uuid' => $device->uuid,
            'device_id' => $device->device_id,
            'registered_at' => $device->last_used_at?->toIso8601String(),
        ], $device->wasRecentlyCreated ? 201 : 200);
    }

    /**
     * Cheap liveness ping keeping `last_used_at` current for the "active since"
     * audience filter, without a full re-registration.
     */
    public function heartbeat(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'device_id' => ['required', 'string', 'max:64'],
        ]);

        UserDevice::query()
            ->where('user_id', $request->user()->id)
            ->where('device_id', $validated['device_id'])
            ->update(['last_used_at' => now()]);

        return response()->json(['ok' => true]);
    }

    /**
     * Unregister on logout or opt-out, scoped to the caller's own devices.
     */
    public function destroy(Request $request, TopicSubscriber $topics): JsonResponse
    {
        $validated = $request->validate([
            'device_id' => ['required', 'string', 'max:64'],
        ]);

        $device = UserDevice::query()
            ->where('user_id', $request->user()->id)
            ->where('device_id', $validated['device_id'])
            ->first();

        if ($device !== null) {
            // Without this, the topic keeps delivering to a forgotten device.
            $topics->releaseDevice($device);
            $device->delete();
        }

        return response()->json(null, 204);
    }
}
