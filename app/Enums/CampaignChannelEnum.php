<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * How a campaign is delivered. Every channel renders the campaign's shared
 * message (title, body, image, action URL); {@see self::contentKeys()} names the
 * extra fields a channel needs on top of that, stored in `campaigns.content`.
 *
 * Adding a channel is one case here plus one
 * {@see \App\Support\Notifications\Contracts\CampaignChannel} implementation —
 * no schema change.
 */
enum CampaignChannelEnum: string
{
    case Fcm = 'fcm';
    case Mail = 'mail';

    /** The in-app list, which is the only channel a user can catch up on. */
    case Database = 'database';

    /** A text message, to customers only, through {@see \App\Contracts\SmsTransport}. */
    case Sms = 'sms';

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

    /**
     * Keep only the selected channels' content. The compose page keeps every
     * channel's fields mounted, so without this a deselected channel's subject
     * would still be stored and validated.
     *
     * @param  array<string, mixed>  $content
     * @param  array<int, self>  $selected
     * @return array<string, array<string, mixed>>
     */
    public static function pruneContent(array $content, array $selected): array
    {
        $pruned = [];

        foreach ($selected as $channel) {
            $keys = $channel->contentKeys();

            if ($keys === []) {
                continue;
            }

            $values = array_filter(
                array_intersect_key(
                    (array) ($content[$channel->value] ?? []),
                    array_flip($keys),
                ),
                // `false` is kept: for a boolean option it is a real choice,
                // not an absent value, and dropping it would silently restore
                // the default.
                static fn (mixed $value): bool => ! in_array($value, [null, '', []], true),
            );

            if ($values !== []) {
                $pruned[$channel->value] = $values;
            }
        }

        return $pruned;
    }

    /**
     * Which campaign column a content key falls back to when the channel has no
     * override for it. A key absent from here is channel-specific.
     *
     * @return array<string, string>
     */
    public static function sharedFallbacks(): array
    {
        return [
            'title' => 'title',
            'body' => 'body',
            // An email subject is a headline, so it falls back to the title.
            'subject' => 'title',
            // `image`, `action_url`, `link` and `data` are deliberately absent:
            // there is no shared column behind them any more, because what a
            // push image should be and what an email hero should be are rarely
            // the same picture.
        ];
    }

    public static function fromValues(array $values): array
    {
        return array_values(array_filter(
            array_map(self::tryFrom(...), $values),
        ));
    }

    public function label(): string
    {
        return match ($this) {
            self::Fcm => 'Push notification',
            self::Mail => 'Email',
            self::Database => 'In-app',
            self::Sms => 'SMS',
        };
    }

    /**
     * Every `content` key this channel understands.
     *
     * Most are OVERRIDES of the shared message rather than additions: absent
     * means "use the campaign's own value", which is what lets the composer keep
     * each channel's section closed until an operator actually wants to differ.
     * The rest are channel-specific and have no shared equivalent.
     *
     * The form request prunes the payload with these before validating; the
     * controller persists only these keys.
     *
     * @return array<int, string>
     */
    public function contentKeys(): array
    {
        return match ($this) {
            self::Fcm => ['title', 'body', 'image', 'action_url', 'sound', 'data'],
            // No image or link: the rich-text body already inserts both, and a
            // second set of fields would just compete with it.
            self::Mail => ['subject', 'title', 'html', 'attachments'],
            self::Database => ['title', 'body', 'link'],
            self::Sms => ['body'],
        };
    }
}
