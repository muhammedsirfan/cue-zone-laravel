<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * What kind of message a campaign is. A user's opt-out is stored per
 * (channel x category), so this is what a preference is matched against.
 */
enum NotificationCategoryEnum: string
{
    /** Sign-in alerts, password changes. Never opt-outable. */
    case Security = 'security';

    /** Order updates, billing, account notices. */
    case Account = 'account';

    /**
     * Transactional service messages (a booking reminder, a delivery change).
     * Push and in-app only: it needs no marketing opt-in, and it is never sent
     * to a topic, because it concerns one person rather than a subscriber list.
     */
    case Service = 'service';

    /** Promotions and announcements. */
    case Marketing = 'marketing';

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * @return array<int, array{label: string, value: string, optOutable: bool, topicable: bool, channels: array<int, string>}>
     */
    public static function options(): array
    {
        return array_map(
            static fn (self $case): array => [
                'channels' => array_map(
                    static fn (CampaignChannelEnum $channel): string => $channel->value,
                    $case->channels(),
                ),
                'label' => $case->label(),
                'optOutable' => $case->isOptOutable(),
                'topicable' => $case->isTopicable(),
                'value' => $case->value,
            ],
            self::cases(),
        );
    }

    /**
     * Every category a topic campaign may target. Security and Service are
     * excluded: they must reach a specific person, not a broadcast list.
     *
     * @return array<int, self>
     */
    public static function topicable(): array
    {
        return array_values(array_filter(
            self::cases(),
            static fn (self $case): bool => $case->isTopicable(),
        ));
    }

    /**
     * @return array<int, array{label: string, value: string}>
     */
    public static function topicOptions(): array
    {
        return array_map(
            static fn (self $case): array => [
                'label' => $case->label(),
                'value' => $case->topic(),
            ],
            self::topicable(),
        );
    }

    public static function fromTopic(string $topic): ?self
    {
        foreach (self::cases() as $case) {
            if ($case->topic() === $topic) {
                return $case;
            }
        }

        return null;
    }

    public function label(): string
    {
        return ucfirst($this->value);
    }

    /**
     * Security messages reach the user regardless of preference. Enforced both
     * where a preference is written and where the audience is resolved, so a
     * hand-crafted request cannot mute them.
     */
    public function isOptOutable(): bool
    {
        return $this !== self::Security;
    }

    /**
     * Whether a topic may carry this category. A topic is a list people join and
     * leave, so a category that must reach one person (Security) or that is
     * delivered per person (Service) never becomes one.
     */
    public function isTopicable(): bool
    {
        return ! in_array($this, [self::Security, self::Service], true);
    }

    /**
     * The channels this category may be sent on. Service has no email: it is a
     * push and in-app category. Security is never texted.
     *
     * @return array<int, CampaignChannelEnum>
     */
    public function channels(): array
    {
        return match ($this) {
            self::Service => [CampaignChannelEnum::Fcm, CampaignChannelEnum::Database],
            // A text cannot be a security alert: SMS is the channel an attacker spoofs and a number gets recycled.
            self::Security => [CampaignChannelEnum::Fcm, CampaignChannelEnum::Mail, CampaignChannelEnum::Database],
            default => CampaignChannelEnum::cases(),
        };
    }

    /**
     * Whether a customer who never touched this category's switch is
     * subscribed. Security is always on, whatever the config says; a category
     * the config does not list is off, so consent is never assumed.
     */
    public function customerDefault(): bool
    {
        return ! $this->isOptOutable()
            || (bool) config("campaigns.customer_defaults.{$this->value}", false);
    }

    public function supportsChannel(CampaignChannelEnum $channel): bool
    {
        return in_array($channel, $this->channels(), true);
    }

    /**
     * The FCM topic carrying this category.
     *
     * Topics mirror categories rather than being free-form, so a topic send
     * reaches exactly the people who have not opted out of that category. A
     * free-text topic would route around the preference table entirely.
     *
     * Firebase permits `[a-zA-Z0-9-_.~%]` only, which this satisfies.
     */
    public function topic(): string
    {
        return "category-{$this->value}";
    }

    /**
     * The FCM topic carrying this category to customer devices. Kept apart from
     * {@see self::topic()} so a staff topic campaign never reaches a customer's
     * phone, and a customer is subscribed only to the ones they consented to.
     */
    public function customerTopic(): string
    {
        return "customer.{$this->value}";
    }
}
