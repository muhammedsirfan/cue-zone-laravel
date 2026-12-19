<?php

declare(strict_types=1);

namespace App\Support\Fcm;

use App\Enums\CampaignChannelEnum;
use App\Enums\NotificationCategoryEnum;
use App\Helpers\FileHelper;
use App\Models\NotificationCampaign;
use Kreait\Firebase\Messaging\CloudMessage;

/**
 * The payload of a single push, independent of who receives it. Defines the
 * wire format for web, Android and iOS.
 */
final readonly class PushMessage
{
    /** Keys the campaign sets itself; custom data may not use them. */
    public const array RESERVED_DATA_KEYS = ['title', 'body', 'image', 'link', 'sound'];

    /**
     * @param  array<string, string>  $data
     * @param  string|null  $tag  Groups notifications the OS may collapse together.
     *                            Defaults per campaign, so two campaigns never
     *                            silently replace one another.
     * @param  bool  $sound  Whether the device alerts audibly. See
     *                       {@see self::toDataPayload()} for why it is a string
     *                       on the wire.
     * @param  NotificationCategoryEnum|null  $category  Picks the Android notification channel
     *                                                   through `push.android_channels`.
     */
    public function __construct(
        public string $title,
        public string $body,
        public ?string $image = null,
        public ?string $actionUrl = null,
        public array $data = [],
        public ?string $tag = null,
        public bool $sound = true,
        public ?NotificationCategoryEnum $category = null,
    ) {}

    public static function fromCampaign(NotificationCampaign $campaign): self
    {
        $channel = CampaignChannelEnum::Fcm;
        $content = $campaign->contentFor($channel);

        /** @var array<string, string> $data */
        $data = (array) ($content['data'] ?? []);

        return new self(
            // Each field is the channel's own override where one was written,
            // and the shared message otherwise.
            title: (string) $campaign->valueFor($channel, 'title'),
            body: (string) $campaign->valueFor($channel, 'body'),
            // Resolved, not raw: the campaign stores the canonical `disk:path`
            // reference (per .ai/rules/uploads.md), and FCM and the browser both
            // need a URL. Shipping the reference meant every push image silently
            // failed to render.
            image: FileHelper::url($campaign->valueFor($channel, 'image')),
            actionUrl: $campaign->valueFor($channel, 'action_url'),
            data: $data,
            // Per campaign, so a second campaign alerts instead of silently
            // replacing the first. Custom data may still set `tag` to collapse a series.
            tag: $campaign->uuid,
            sound: (bool) ($content['sound'] ?? true),
            category: $campaign->category,
        );
    }

    /**
     * Every value FCM carries in `data` must be a string, which is why `sound`
     * is emitted as "1"/"0" rather than a boolean — casting `false` would give
     * an empty string and be dropped by the filter below, silently flipping the
     * option back on in the service worker.
     *
     * @return array<string, string>
     */
    public function toDataPayload(): array
    {
        $payload = array_map(
            static fn (mixed $value): string => (string) $value,
            array_filter([
                // Custom data first: a built-in key must win, or an operator's `link` entry
                // would replace the validated action URL.
                ...$this->data,
                'title' => $this->title,
                'body' => $this->body,
                'image' => $this->image,
                'link' => $this->actionUrl,
                // A deliberate `tag` in custom data still wins, so a series can collapse into one notification.
                'tag' => $this->data['tag'] ?? $this->tag,
            ], static fn (mixed $value): bool => $value !== null && $value !== ''),
        );

        $payload['sound'] = $this->sound ? '1' : '0';

        return $payload;
    }

    /**
     * Data-only for web: a `notification` block would be rendered by the browser
     * *and* by the service worker, showing the same push twice. Android and iOS
     * keep their native config blocks, since the OS presents those.
     */
    public function toCloudMessage(): CloudMessage
    {
        $data = $this->toDataPayload();

        return CloudMessage::new()
            ->withData($data)
            ->withAndroidConfig([
                'priority' => 'high',
                // No click_action: Android reads it as an intent action name, so a
                // URL there matched no activity and a tap opened nothing. The app
                // routes the tap from data.link instead.
                'notification' => array_filter([
                    'title' => $this->title,
                    'body' => $this->body,
                    'image' => $this->image,
                    'channel_id' => $this->androidChannelId(),
                    // Silent means no sound key at all; Android O+ also lets the channel decide.
                    'sound' => $this->sound ? 'default' : null,
                ]),
            ])
            ->withApnsConfig([
                'headers' => ['apns-priority' => '10'],
                'payload' => [
                    'aps' => [
                        'alert' => ['title' => $this->title, 'body' => $this->body],
                    ] + ($this->sound ? ['sound' => 'default'] : []),
                ],
            ])
            ->withWebPushConfig($this->webPushConfig());
    }

    /**
     * The silent channel when sound is off, else the app's channel for this category,
     * `general` when the category is unknown or unmapped. The ids must match the channels the Flutter app creates.
     */
    private function androidChannelId(): string
    {
        if (! $this->sound) {
            return (string) config('push.android_silent_channel', 'silent');
        }

        $channels = (array) config('push.android_channels', []);

        $key = $this->category instanceof NotificationCategoryEnum ? $this->category->value : '';

        return (string) ($channels[$key] ?? 'general');
    }

    /**
     * `fcm_options` is omitted rather than left empty: an empty PHP array
     * encodes as a JSON array, and FCM rejects the whole message with
     * "Proto field is not repeating, cannot start list".
     *
     * @return array<string, array<string, string>>
     */
    private function webPushConfig(): array
    {
        $config = [
            'headers' => [
                'Urgency' => 'high',
                'TTL' => '86400',
            ],
        ];

        if ($this->actionUrl !== null && $this->actionUrl !== '') {
            $config['fcm_options'] = ['link' => $this->actionUrl];
        }

        return $config;
    }
}
