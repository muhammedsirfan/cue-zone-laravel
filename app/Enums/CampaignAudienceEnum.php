<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\ViewerTimezone;

/**
 * How a campaign chooses who to reach. Filters, Users and Devices resolve to
 * staff device tokens via {@see \App\Support\Fcm\DeviceAudience}; Topic hands
 * the fan-out to Firebase. Customers and CustomerList reach mobile-app
 * customers, who are a separate population: a staff audience never resolves a
 * customer, and a customer audience never resolves staff.
 */
enum CampaignAudienceEnum: string
{
    case Filters = 'filters';
    case Users = 'users';
    case Devices = 'devices';
    case Topic = 'topic';

    /** Every customer who consents to the channel and category, optionally narrowed by locale and platform. */
    case Customers = 'customers';

    /** Specific customers, by uuid. Consent still applies. */
    case CustomerList = 'customer_list';

    /** Push only: every customer device subscribed to the category's `customer.*` topic. */
    case CustomerTopic = 'customer_topic';

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * @return array<int, array{label: string, value: string}>
     */
    public static function options(): array
    {
        return array_map(
            static fn (self $case): array => ['label' => $case->label(), 'value' => $case->value],
            self::cases(),
        );
    }

    public function label(): string
    {
        return match ($this) {
            self::Filters => 'User filters',
            self::Users => 'Specific users',
            self::Devices => 'Device attributes',
            self::Topic => 'Topic',
            self::Customers => 'Customers',
            self::CustomerList => 'Specific customers',
            self::CustomerTopic => 'Customers by topic',
        };
    }

    /**
     * The filter keys this mode uses. The form request prunes the payload with
     * these before validating; the controller persists only these keys.
     *
     * @return array<int, string>
     */
    public function filterKeys(): array
    {
        return match ($this) {
            self::Users => ['user_uuids'],
            self::Devices => ['platforms', 'app_versions', 'active_since'],
            self::Filters => [
                'roles', 'user_status', 'search', 'registered_from', 'registered_to',
                'platforms', 'app_versions', 'active_since',
            ],
            self::Customers => ['locales', 'platforms'],
            self::CustomerList => ['customer_uuids'],
            self::Topic, self::CustomerTopic => [],
        };
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function pruneFilters(array $filters): array
    {
        $pruned = array_filter(
            array_intersect_key($filters, array_flip($this->filterKeys())),
            static fn (mixed $value): bool => ! in_array($value, [null, '', []], true),
        );

        // The send runs on a queue with no viewer cookie, so the dates keep the zone they were picked in.
        if (isset($pruned['registered_from']) || isset($pruned['registered_to']) || isset($pruned['active_since'])) {
            $pruned['timezone'] = ViewerTimezone::name();
        }

        return $pruned;
    }

    public function resolvesToTokens(): bool
    {
        return ! $this->isTopic();
    }

    /**
     * Firebase fans a topic out itself, so there is no list of people or devices here.
     */
    public function isTopic(): bool
    {
        return in_array($this, [self::Topic, self::CustomerTopic], true);
    }

    /**
     * The FCM topic this audience sends to, null when it is not a topic send.
     * Staff and customer topics are kept apart so neither reaches the other.
     */
    public function topicFor(NotificationCategoryEnum $category): ?string
    {
        return match ($this) {
            self::Topic => $category->topic(),
            self::CustomerTopic => $category->customerTopic(),
            default => null,
        };
    }

    public function isCustomer(): bool
    {
        return in_array($this, [self::Customers, self::CustomerList], true);
    }

    /**
     * Every audience that reaches customers, which is where the customer
     * protections (link allow-list, send-time author check) must apply.
     */
    public function reachesCustomers(): bool
    {
        return $this->isCustomer() || $this === self::CustomerTopic;
    }

    /**
     * Staff audiences, which are the ones a user (not a customer) resolves from.
     */
    public function isStaff(): bool
    {
        return ! $this->isCustomer() && $this !== self::CustomerTopic;
    }

    /**
     * A topic is a Firebase subscriber list, so there are no people to write
     * in-app entries for. SMS reaches customers only: staff have no phone
     * number in the foundation. Every other mode reaches its people on every
     * other channel.
     */
    public function offersChannel(CampaignChannelEnum $channel): bool
    {
        return match (true) {
            $this === self::CustomerTopic => $channel === CampaignChannelEnum::Fcm,
            $this->isTopic() => $channel !== CampaignChannelEnum::Database && $channel !== CampaignChannelEnum::Sms,
            $this->isCustomer() => true,
            default => $channel !== CampaignChannelEnum::Sms,
        };
    }

    /**
     * Security and Account ignore or default past consent, which is fine for a
     * message to one named person but not for a broadcast to every customer,
     * whether by list of devices or by topic.
     */
    public function offersCategory(NotificationCategoryEnum $category): bool
    {
        return ! in_array($this, [self::Customers, self::CustomerTopic], true)
            || ! in_array($category, [NotificationCategoryEnum::Security, NotificationCategoryEnum::Account], true);
    }

    /**
     * Why a channel is unavailable for this audience, for the form and the
     * validator to share; null when it is offered.
     */
    public function channelRefusal(CampaignChannelEnum $channel): ?string
    {
        if ($this->offersChannel($channel)) {
            return null;
        }

        return match (true) {
            $this === self::CustomerTopic && $channel !== CampaignChannelEnum::Sms => 'customer_topic_push_only',
            $channel === CampaignChannelEnum::Sms => 'sms_customers_only',
            default => 'topic_no_inbox',
        };
    }
}
