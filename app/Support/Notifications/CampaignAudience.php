<?php

declare(strict_types=1);

namespace App\Support\Notifications;

use App\Enums\CampaignChannelEnum;
use App\Enums\NotificationCategoryEnum;
use App\Models\NotificationCampaign;
use App\Models\User;
use App\Support\ViewerTimezone;
use Illuminate\Contracts\Database\Eloquent\Builder as BuilderContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\LazyCollection;
use RuntimeException;
use Throwable;

/**
 * Turns a campaign's stored filter payload into the USERS it will reach, and
 * owns the three constraints every channel shares: the demographic filters,
 * panel isolation, and the recipient's opt-out.
 *
 * Channels that address users directly (mail) consume this. Channels that
 * address something a user owns (push, which sends to devices) compose on
 * {@see \App\Support\Fcm\DeviceAudience}, which delegates its user-side
 * constraints back here so the two can never disagree.
 *
 * Device-level filters (`platforms`, `app_versions`, `active_since`) are
 * meaningless outside push and are deliberately not applied here.
 */
final readonly class CampaignAudience
{
    /**
     * @param  array<string, mixed>  $filters
     */
    private function __construct(
        private array $filters,
        private ?User $actor = null,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     */
    public static function fromArray(array $filters, ?User $actor = null): self
    {
        return new self($filters, $actor);
    }

    public static function fromCampaign(NotificationCampaign $campaign): self
    {
        $creator = $campaign->creator;

        // A campaign that records an author we cannot resolve must not silently
        // become unrestricted. The companion case — an author who resolves but
        // holds no roles, which is exactly what erasure leaves behind — is
        // handled in applyUserConstraints(): it reaches nobody rather than
        // everybody.
        if ($campaign->created_by !== null && ! $creator instanceof User) {
            throw new RuntimeException(
                "Campaign [{$campaign->uuid}] records an author that no longer resolves; refusing to send unscoped."
            );
        }

        return new self($campaign->filters ?? [], $creator);
    }

    /**
     * Every constraint a recipient must satisfy, applied to a `User` query.
     *
     * Public because {@see \App\Support\Fcm\DeviceAudience} reaches through a
     * `whereHas('user', ...)` to apply exactly the same rules to the owner of
     * each device.
     *
     * @param  BuilderContract<User>  $query
     */
    public function applyUserConstraints(
        BuilderContract $query,
        CampaignChannelEnum $channel,
        NotificationCategoryEnum $category,
    ): void {
        $this->constrainUsers($query);

        // Panel isolation comes from the actor, never the payload, so a staff
        // operator cannot hand-craft filters reaching into the admin panel.
        $this->constrainToActorPanel($query);

        $query->acceptsNotification($channel, $category);
    }

    /**
     * @return Builder<User>
     */
    public function query(CampaignChannelEnum $channel, NotificationCategoryEnum $category): Builder
    {
        return User::query()->tap(
            fn (Builder $query) => $this->applyUserConstraints($query, $channel, $category),
        );
    }

    public function userCount(CampaignChannelEnum $channel, NotificationCategoryEnum $category): int
    {
        return $this->query($channel, $category)->count();
    }

    /**
     * Streamed rather than materialised: a campaign may target every user.
     *
     * @return LazyCollection<int, User>
     */
    public function users(CampaignChannelEnum $channel, NotificationCategoryEnum $category): LazyCollection
    {
        return $this->query($channel, $category)->lazyById(1000);
    }

    /**
     * Narrow recipients to the actor's own panel.
     *
     * Three outcomes, and the third is the one a single nullable panel string
     * could not express. No actor at all means a system-level send (a console
     * command, a test) and is unrestricted; a super-admin acts across every
     * panel and is likewise unrestricted; anyone else is pinned to their panel.
     *
     * A user who holds NO role has no panel, and used to fall through the null
     * check into "unrestricted" — the widest possible audience, granted for want
     * of any authority at all. Erasure produces precisely that state
     * (`syncRoles([])`, then soft-delete), so a campaign authored by someone
     * since erased would have gone out to every user in every panel. They now
     * reach nobody.
     *
     * @param  BuilderContract<User>  $query
     */
    private function constrainToActorPanel(BuilderContract $query): void
    {
        if (! $this->actor instanceof User || $this->actor->isSuperAdmin()) {
            return;
        }

        $panel = $this->actor->panel()?->value;

        if ($panel === null) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->whereHas(
            'roles',
            fn (BuilderContract $role) => $role->where('panel', $panel),
        );
    }

    /**
     * @param  BuilderContract<User>  $query
     */
    private function constrainUsers(BuilderContract $query): void
    {
        $explicit = $this->list('user_uuids');

        // Named recipients are exact: demographic filters must not narrow them.
        if ($explicit !== []) {
            $query->whereIn('uuid', $explicit);

            return;
        }

        $query
            ->when($this->list('user_status'), fn (BuilderContract $q, array $v) => $q->whereIn('status', $v))
            ->when($this->string('search'), fn (BuilderContract $q, string $term) => $q->where(
                fn (BuilderContract $inner) => $inner
                    ->where('name', 'like', "%{$term}%")
                    ->orWhere('email', 'like', "%{$term}%"),
            ))
            // Plain comparisons against day boundaries, not `whereDate`: that wraps
            // the column in DATE(), which makes the predicate non-sargable and
            // full-scans `users`. DataTable's DateRangeFilter already fixed this
            // trap; the audience resolver was missed. `< next day` rather than
            // `<= that day` so a timestamp late on the final day still counts.
            // Midnight is the viewer's midnight, converted to UTC: the column
            // stores UTC, but "15 January" means their 15th.
            ->when(
                $this->date('registered_from'),
                fn (BuilderContract $q, Carbon $date) => $q->where('created_at', '>=', $date->copy()->startOfDay()->utc()),
            )
            ->when(
                $this->date('registered_to'),
                fn (BuilderContract $q, Carbon $date) => $q->where('created_at', '<', $date->copy()->addDay()->startOfDay()->utc()),
            )
            ->when($this->list('roles'), fn (BuilderContract $q, array $v) => $q->whereHas(
                'roles',
                fn (BuilderContract $r) => $r->whereIn('name', $v),
            ));
    }

    /**
     * @return array<int, string>
     */
    private function list(string $key): array
    {
        $value = $this->filters[$key] ?? [];

        if (! is_array($value)) {
            $value = [$value];
        }

        return array_values(array_filter(
            array_map(static fn (mixed $item): string => (string) $item, $value),
            static fn (string $item): bool => $item !== '',
        ));
    }

    private function string(string $key): ?string
    {
        $value = $this->filters[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    private function date(string $key): ?Carbon
    {
        $value = $this->string($key);

        if ($value === null) {
            return null;
        }

        try {
            return Carbon::parse($value, $this->string('timezone') ?? ViewerTimezone::name());
        } catch (Throwable) {
            return null;
        }
    }
}
