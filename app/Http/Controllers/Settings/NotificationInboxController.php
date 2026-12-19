<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Enums\NotificationCategoryEnum;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The caller's own in-app notifications. Self-scoped throughout: there is no
 * GateHelper check because there is no way to address anyone else's inbox.
 */
final class NotificationInboxController extends Controller
{
    /** How many the bell shows before "view all". */
    private const int PAGE_SIZE = 15;

    private const int HISTORY_PAGE_SIZE = 20;

    /**
     * JSON rather than an Inertia prop: the bell polls, and re-rendering the
     * whole page to refresh a badge would be wasteful.
     */
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $category = $this->category($request);

        return response()->json([
            'unread' => $user->unreadNotifications()->count(),
            'unread_by_category' => $this->unreadByCategory($user),
            'notifications' => $user->notifications()
                ->when($category !== null, fn ($query) => $query->where('data->category', $category))
                ->latest()
                ->limit(self::PAGE_SIZE)
                ->get()
                ->map(fn (DatabaseNotification $notification): array => $this->present($notification))
                ->all(),
        ]);
    }

    /**
     * The full, paginated list the bell links to. A shared page rather than a
     * panel one: the inbox is the caller's own, whichever panel they are in.
     */
    public function history(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $category = $this->category($request);

        return Inertia::render('notifications/index', [
            'category' => $category,
            'unread' => $user->unreadNotifications()->count(),
            'unreadByCategory' => $this->unreadByCategory($user),
            'notifications' => $user->notifications()
                ->when($category !== null, fn ($query) => $query->where('data->category', $category))
                ->latest()
                ->paginate(self::HISTORY_PAGE_SIZE)
                ->withQueryString()
                ->through(fn (DatabaseNotification $notification): array => $this->present($notification)),
        ]);
    }

    public function markRead(Request $request, string $notification): JsonResponse
    {
        $this->ownNotification($request, $notification)->markAsRead();

        return response()->json(['ok' => true]);
    }

    public function markAllRead(Request $request): RedirectResponse
    {
        $category = $this->category($request);

        $request->user()->unreadNotifications()
            ->when($category !== null, fn ($query) => $query->where('data->category', $category))
            ->update(['read_at' => now()]);

        return back();
    }

    public function destroy(Request $request, string $notification): JsonResponse
    {
        $this->ownNotification($request, $notification)->delete();

        return response()->json(null, 204);
    }

    /**
     * Scoped to the caller, so an id belonging to someone else is a 404 rather
     * than a read of their notification.
     */
    private function ownNotification(Request $request, string $id): DatabaseNotification
    {
        /** @var DatabaseNotification */
        return $request->user()->notifications()->whereKey($id)->firstOrFail();
    }

    private function category(Request $request): ?string
    {
        return $request->validate([
            'category' => ['nullable', 'string', Rule::in(NotificationCategoryEnum::values())],
        ])['category'] ?? null;
    }

    /**
     * Always unfiltered, so the bell can badge every category while one is open.
     *
     * @return array<string, int>
     */
    private function unreadByCategory(User $user): array
    {
        $counts = $user->unreadNotifications()
            ->reorder()
            ->toBase()
            ->selectRaw("json_unquote(json_extract(data, '$.category')) as category, count(*) as total")
            ->groupBy('category')
            ->pluck('total', 'category');

        return collect(NotificationCategoryEnum::values())
            ->mapWithKeys(fn (string $category): array => [$category => (int) ($counts[$category] ?? 0)])
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function present(DatabaseNotification $notification): array
    {
        return [
            'id' => $notification->id,
            'title' => $notification->data['title'] ?? 'Notification',
            'body' => $notification->data['body'] ?? '',
            'link' => $notification->data['link'] ?? null,
            'category' => $notification->data['category'] ?? null,
            'read_at' => $notification->read_at?->toIso8601String(),
            'created_at' => $notification->created_at?->toIso8601String(),
        ];
    }
}
