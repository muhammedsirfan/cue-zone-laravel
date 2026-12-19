<?php

declare(strict_types=1);

namespace App\Support\Notifications;

use App\Contracts\ResolvesCustomerSmsNumbers;
use App\Enums\ActionEnum;
use App\Enums\CampaignAudienceEnum;
use App\Enums\CampaignChannelEnum;
use App\Enums\FoundationEntity;
use App\Enums\NotificationCategoryEnum;
use App\Models\Customer;
use App\Models\NotificationCampaign;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\LazyCollection;

/**
 * Turns a customer campaign's filters into the CUSTOMERS it will reach.
 *
 * The consent check is part of the query, not a step before it, so every send
 * that streams this query (including a queued one that runs hours after the
 * campaign was composed) sees consent as it is at that moment.
 *
 * Staff audiences never come through here and customer audiences never come
 * through {@see CampaignAudience}, so one population cannot reach the other.
 */
final readonly class CustomerCampaignAudience
{
    /**
     * @param  array<string, mixed>  $filters
     */
    private function __construct(
        private CampaignAudienceEnum $audience,
        private array $filters,
        private bool $authorised = true,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     */
    public static function fromArray(CampaignAudienceEnum $audience, array $filters): self
    {
        return new self($audience, $filters);
    }

    public static function fromCampaign(NotificationCampaign $campaign): self
    {
        return new self($campaign->audience, $campaign->filters ?? [], self::authorOf($campaign));
    }

    /**
     * Checked when the send runs, as for staff: an author who has since left, or lost
     * the right to write campaigns, must not have their scheduled send go out.
     */
    public static function authorOf(NotificationCampaign $campaign): bool
    {
        $creator = $campaign->creator;

        return $creator instanceof User
            && $creator->getRawOriginal('deleted_at') === null
            && $creator->can(FoundationEntity::Notifications->key(ActionEnum::Create));
    }

    /**
     * Customers who consent to this (channel, category) and can be reached on
     * the channel.
     *
     * @return Builder<Customer>
     */
    public function query(CampaignChannelEnum $channel, NotificationCategoryEnum $category): Builder
    {
        return Customer::query()->tap(fn (Builder $query) => $this->constrain($query, $channel, $category));
    }

    public function count(CampaignChannelEnum $channel, NotificationCategoryEnum $category): int
    {
        return $this->query($channel, $category)->count();
    }

    /**
     * Customers reachable on at least one of the channels, each counted once.
     *
     * @param  array<int, CampaignChannelEnum>  $channels
     */
    public function recipientCount(array $channels, NotificationCategoryEnum $category): int
    {
        if ($channels === []) {
            return 0;
        }

        return Customer::query()
            ->where(function (Builder $query) use ($channels, $category): void {
                foreach ($channels as $channel) {
                    $query->orWhereIn('id', $this->query($channel, $category)->select('id'));
                }
            })
            ->count();
    }

    /**
     * Applied to a `Customer` query, also by {@see \App\Support\Fcm\CustomerDeviceAudience}
     * through `whereHas('customer', ...)`, so push and the other channels
     * cannot disagree about who is a valid recipient.
     *
     * @param  Builder<Customer>  $query
     */
    public function constrain(Builder $query, CampaignChannelEnum $channel, NotificationCategoryEnum $category): void
    {
        if (! $this->audience->isCustomer() || ! $this->authorised) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->active()->whereNull('erased_at')->acceptsNotification($channel, $category);

        if ($this->audience === CampaignAudienceEnum::CustomerList) {
            $query->whereIn('uuid', $this->list('customer_uuids'));
        }

        if ($this->audience === CampaignAudienceEnum::Customers) {
            $this->constrainLocales($query);
        }

        match ($channel) {
            CampaignChannelEnum::Fcm => $query->whereHas('devices', fn (Builder $device) => $device
                ->pushable()
                ->when($this->list('platforms'), fn (Builder $q, array $v) => $q->whereIn('platform', $v))),
            CampaignChannelEnum::Mail => $query->whereNotNull('email')->whereNotNull('email_verified_at'),
            CampaignChannelEnum::Sms => app(ResolvesCustomerSmsNumbers::class)->restrict($query),
            CampaignChannelEnum::Database => null,
        };
    }

    /**
     * @return LazyCollection<int, Customer>
     */
    public function customers(CampaignChannelEnum $channel, NotificationCategoryEnum $category): LazyCollection
    {
        return $this->query($channel, $category)->lazyById(1000);
    }

    /**
     * A customer with no stored locale reads the app default, so they match a
     * filter that lists it.
     *
     * @param  Builder<Customer>  $query
     */
    private function constrainLocales(Builder $query): void
    {
        $locales = $this->list('locales');

        if ($locales === []) {
            return;
        }

        $query->where(fn (Builder $inner) => $inner
            ->whereIn('locale', $locales)
            ->when(
                in_array((string) config('app.default_locale'), $locales, true),
                fn (Builder $q) => $q->orWhereNull('locale'),
            ));
    }

    /**
     * @return array<int, string>
     */
    private function list(string $key): array
    {
        $value = $this->filters[$key] ?? [];

        return array_values(array_filter(
            array_map(static fn (mixed $item): string => (string) $item, is_array($value) ? $value : [$value]),
            static fn (string $item): bool => $item !== '',
        ));
    }
}
