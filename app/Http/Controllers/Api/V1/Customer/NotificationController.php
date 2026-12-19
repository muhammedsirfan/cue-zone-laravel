<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Customer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Customer\ListNotificationsRequest;
use App\Http\Resources\Customer\NotificationResource;
use App\Support\Api\CurrentCustomer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Notifications\DatabaseNotification;

/**
 * The caller's own in-app notifications. Self-scoped throughout: an id that
 * belongs to someone else is a 404, never a read of their notification.
 */
final class NotificationController extends Controller
{
    public function index(ListNotificationsRequest $request): AnonymousResourceCollection
    {
        $customer = CurrentCustomer::of($request);

        $query = $request->unreadOnly() ? $customer->unreadNotifications() : $customer->notifications();

        return NotificationResource::collection(
            $query->paginate($request->perPage())->withQueryString(),
        );
    }

    public function markRead(Request $request, string $notification): Response
    {
        $this->own($request, $notification)->markAsRead();

        return response()->noContent();
    }

    public function markAllRead(Request $request): Response
    {
        CurrentCustomer::of($request)->unreadNotifications()->update(['read_at' => now()]);

        return response()->noContent();
    }

    public function destroy(Request $request, string $notification): Response
    {
        $this->own($request, $notification)->delete();

        return response()->noContent();
    }

    private function own(Request $request, string $id): DatabaseNotification
    {
        /** @var DatabaseNotification */
        return CurrentCustomer::of($request)->notifications()->whereKey($id)->firstOrFail();
    }
}
