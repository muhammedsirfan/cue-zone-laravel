<?php

declare(strict_types=1);

namespace App\Support\Fcm;

use App\Enums\CampaignAudienceEnum;
use App\Enums\CampaignChannelEnum;
use App\Enums\NotificationCategoryEnum;
use App\Models\NotificationCampaign;
use App\Models\User;
use App\Models\UserDevice;
use App\Support\Notifications\CampaignAudience;
use App\Support\ViewerTimezone;
use Illuminate\Contracts\Database\Eloquent\Builder as BuilderContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\LazyCollection;

/**
 * The push channel's view of a campaign's audience: the DEVICES it will reach.
 *
 * Only the device-level filters live here. Everything about the person behind
 * the device — demographic filters, panel isolation, opt-out — is delegated to
 * {@see CampaignAudience} through a `whereHas('user', ...)`, so push and mail
 * can never disagree about who is a valid recipient.
 */
final readonly class DeviceAudience
{
    /**
     * @param  array<string, mixed>  $filters
     */
    private function __construct(
        private array $filters,
        private CampaignAudience $users,
        private NotificationCategoryEnum $category,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     */
    public static function fromArray(
        array $filters,
        ?User $actor = null,
        NotificationCategoryEnum $category = NotificationCategoryEnum::Marketing,
    ): self {
        return new self($filters, CampaignAudience::fromArray($filters, $actor), $category);
    }

    public static function fromCampaign(NotificationCampaign $campaign): self
    {
        return new self(
            $campaign->filters ?? [],
            CampaignAudience::fromCampaign($campaign),
            $campaign->category,
        );
    }

    /**
     * Topic sends are fanned out by Firebase, so their audience is uncountable.
     */
    public static function isCountable(CampaignAudienceEnum $audience): bool
    {
        return $audience->resolvesToTokens();
    }

    /**
     * @return Builder<UserDevice>
     */
    public function query(): Builder
    {
        return UserDevice::query()
            ->pushable()
            ->when($this->list('platforms'), fn (Builder $q, array $v) => $q->whereIn('platform', $v))
            ->when($this->list('app_versions'), fn (Builder $q, array $v) => $q->whereIn('app_version', $v))
            ->when(
                $this->date('active_since'),
                fn (Builder $q, Carbon $date) => $q->where('last_used_at', '>=', $date->copy()->startOfDay()->utc()),
            )
            ->whereHas('user', fn (BuilderContract $q) => $this->users->applyUserConstraints(
                $q,
                CampaignChannelEnum::Fcm,
                $this->category,
            ));
    }

    public function deviceCount(): int
    {
        return $this->query()->count();
    }

    public function userCount(): int
    {
        return $this->query()->distinct()->count('user_id');
    }

    /**
     * Streamed rather than materialised: a campaign may target a huge device set.
     *
     * @return LazyCollection<int, string>
     */
    public function tokens(): LazyCollection
    {
        return $this->query()
            ->select(['id', 'token'])
            ->lazyById(1000)
            ->map(static fn (UserDevice $device): string => $device->token);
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

        return $value === null ? null : Carbon::parse($value, $this->string('timezone') ?? ViewerTimezone::name());
    }
}
