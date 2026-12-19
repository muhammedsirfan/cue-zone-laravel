<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\Direction;
use App\Support\Tenancy\VendorAccess;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Middleware;
use Lab404\Impersonate\Services\ImpersonateManager;

final class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * Every value that costs a query is wrapped in a closure so Inertia only
     * resolves it when the prop is actually part of the response. Partial
     * reloads — every deferred table fetch and every filter keystroke from
     * `use-server-table.ts` — filter `auth` out by path, so the permission and
     * role lookups below no longer run on requests that never use them.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => fn (): ?array => $user === null ? null : [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'email_verified_at' => $user->email_verified_at,
                    'created_at' => $user->created_at,
                    'updated_at' => $user->updated_at,
                    'status' => $user->status,
                    'locale' => $user->locale,
                ],
                'permissions' => fn (): mixed => $user?->getAllPermissions()->pluck('name') ?? [],
                'roles' => fn (): mixed => $user?->getRoleNames() ?? [],
                'panel' => fn (): ?string => $user?->panel()?->value,
                'vendorAccess' => fn (): ?array => $user?->isVendorUser() ? VendorAccess::map($user) : null,
            ],
            'impersonate' => fn (): ?array => $this->impersonation($request),
            'locale' => fn (): string => app()->getLocale(),
            'locales' => fn (): array => config('app.locales'),
            'direction' => fn (): string => Direction::of(app()->getLocale()),
            // Work counts keyed by `NavItem.badge`; a project replaces this with its own counts.
            'navBadges' => fn (): array => [],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }

    /**
     * Props that never change for the lifetime of a page session.
     *
     * Inertia sends these once and the client replays them from its own cache
     * on subsequent responses, so static configuration stops riding along with
     * every navigation and partial reload.
     *
     * @return array<string, mixed>
     */
    public function shareOnce(Request $request): array
    {
        $locale = app()->getLocale();

        return [
            'datatable' => fn (): array => [
                'perPage' => (int) config('datatable.default_per_page', 10),
                'perPageOptions' => config('datatable.per_page_options', [10, 20, 30, 40, 50, 100]),
            ],
            'privacyNotice' => fn (): bool => filled(config('privacy.notice.contact.email')),
            // Keyed per locale so a client that switches language does not replay the old catalogue.
            'translations' => Inertia::once(fn (): array => $this->translations($locale))->as('translations.'.$locale),
        ];
    }

    /**
     * The UI strings for a locale, with English filling any key it lacks so a
     * half-translated catalogue never renders a raw key.
     *
     * @return array{ui: array<string, mixed>}
     */
    private function translations(string $locale): array
    {
        $english = trans('ui', [], 'en');
        $localised = trans('ui', [], $locale);

        return [
            'ui' => array_replace_recursive(
                is_array($english) ? $english : [],
                is_array($localised) ? $localised : [],
            ),
        ];
    }

    /**
     * The active impersonation session, or null when not impersonating. Drives
     * the "you are impersonating …" banner and its exit button on the frontend.
     *
     * @return array{active: true, impersonator: ?string, user: string}|null
     */
    private function impersonation(Request $request): ?array
    {
        $user = $request->user();

        if ($user === null || ! $user->isImpersonated()) {
            return null;
        }

        $impersonatorId = app(ImpersonateManager::class)->getImpersonatorId();

        return [
            'active' => true,
            'impersonator' => $impersonatorId !== null ? User::query()->find($impersonatorId)?->name : null,
            'user' => $user->name,
        ];
    }
}
