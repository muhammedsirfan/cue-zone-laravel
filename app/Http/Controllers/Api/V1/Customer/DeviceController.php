<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Customer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\RegisterDeviceRequest;
use App\Http\Resources\Customer\CustomerDeviceResource;
use App\Models\CustomerDevice;
use App\Support\Api\CurrentCustomer;
use App\Support\Notifications\TopicSubscriber;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Push device registry for the signed-in customer.
 *
 * Shares its payload rules with the staff endpoint
 * ({@see RegisterDeviceRequest}) and its token handling with
 * {@see \App\Models\UserDevice} ({@see \App\Traits\HasPushToken}); only the owner
 * differs. Every query is scoped to the caller, so there is no policy check.
 */
final class DeviceController extends Controller
{
    /**
     * Register a device, or refresh a known one. Repeated calls with the same
     * `device_id` update a single row.
     */
    public function store(RegisterDeviceRequest $request, TopicSubscriber $topics): CustomerDeviceResource|JsonResponse
    {
        $customer = CurrentCustomer::of($request);
        $validated = $request->validated();

        $existing = CustomerDevice::query()
            ->where('customer_id', $customer->id)
            ->where('device_id', $validated['device_id'])
            ->first();

        $device = CustomerDevice::register($customer, [
            ...$validated,
            'ip_address' => $request->ip(),
        ]);

        // Topics come from the server, never from the payload.
        $topics->syncCustomerDevice($device, $customer, $existing?->token);

        if ($device->wasRecentlyCreated) {
            return CustomerDeviceResource::make($device)->response()->setStatusCode(201);
        }

        return CustomerDeviceResource::make($device);
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        return CustomerDeviceResource::collection(
            CustomerDevice::query()
                ->where('customer_id', CurrentCustomer::of($request)->id)
                ->latest('last_used_at')
                ->get(),
        );
    }

    /**
     * Sign-out. Unsubscribes first: dropping the row alone would leave the token
     * subscribed at Firebase, so topic sends would keep addressing a phone the
     * customer has signed out of.
     *
     * @throws ModelNotFoundException when the customer has no device with this id
     */
    public function destroy(Request $request, string $deviceId, TopicSubscriber $topics): Response
    {
        $device = CustomerDevice::query()
            ->where('customer_id', CurrentCustomer::of($request)->id)
            ->where('device_id', $deviceId)
            ->firstOrFail();

        $topics->releaseDevice($device);
        $device->delete();

        return response()->noContent();
    }
}
