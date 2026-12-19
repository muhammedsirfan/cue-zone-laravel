<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CampaignAudienceEnum;
use App\Enums\CampaignChannelEnum;
use App\Enums\CampaignStateEnum;
use App\Enums\NotificationCategoryEnum;
use App\Traits\HasUuid;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/**
 * One push send: its content, audience, and outcome. Uses `state`
 * ({@see CampaignStateEnum}) for its lifecycle rather than the HasStatus trait.
 *
 * @property CampaignAudienceEnum $audience
 * @property NotificationCategoryEnum $category
 *
 * @mixin IdeHelperNotificationCampaign
 */
#[Fillable([
    'title',
    'body',
    'channels',
    'content',
    'category',
    'audience',
    'filters',
    'topic',
    'state',
    'scheduled_at',
    'sent_at',
    'failure_reason',
    'recipients_count',
    'sent_count',
    'failed_count',
    'created_by',
])]
final class NotificationCampaign extends Model implements AuditableContract
{
    /** @use HasFactory<\Database\Factories\NotificationCampaignFactory> */
    use Auditable, HasFactory, HasUuid, SoftDeletes;

    /**
     * `withTrashed`: the creator's panel is the boundary this campaign was
     * composed under, and it must survive them leaving. Without it a scheduled
     * campaign whose author is offboarded before the send date resolves its
     * creator to null — which CampaignAudience could not distinguish from a
     * super-admin, so the panel constraint was dropped and the send fanned out
     * to every panel.
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    /**
     * @return HasMany<CampaignChannelDelivery, $this>
     */
    public function deliveries(): HasMany
    {
        return $this->hasMany(CampaignChannelDelivery::class, 'campaign_id');
    }

    /**
     * The selected channels as enum cases, skipping any value that no longer
     * maps to a case (a channel removed after the campaign was composed).
     *
     * @return array<int, CampaignChannelEnum>
     */
    public function channelCases(): array
    {
        return CampaignChannelEnum::fromValues($this->channels ?? []);
    }

    /**
     * One channel's stored overrides, exactly as saved.
     *
     * @return array<string, mixed>
     */
    public function contentFor(CampaignChannelEnum $channel): array
    {
        return (array) ($this->content[$channel->value] ?? []);
    }

    /**
     * What a channel should actually render for one field: its own override if
     * the operator wrote one, otherwise the shared message.
     *
     * This is what lets the composer keep every channel section closed by
     * default — an untouched channel simply inherits, so there is nothing to
     * fill in unless it genuinely needs to differ.
     */
    public function valueFor(CampaignChannelEnum $channel, string $key): mixed
    {
        $override = $this->contentFor($channel)[$key] ?? null;

        if (! in_array($override, [null, '', []], true)) {
            return $override;
        }

        $fallback = CampaignChannelEnum::sharedFallbacks()[$key] ?? null;

        // No shared equivalent: a channel-specific field with nothing to inherit.
        return $fallback === null ? null : $this->{$fallback};
    }

    /**
     * Whether this channel differs from the shared message at all. Drives the
     * "Overridden" hint on the composer's channel section.
     */
    public function overrides(CampaignChannelEnum $channel): bool
    {
        return $this->contentFor($channel) !== [];
    }

    /**
     * Scheduled campaigns whose send time has arrived.
     *
     * @param  Builder<self>  $query
     */
    #[\Illuminate\Database\Eloquent\Attributes\Scope]
    protected function due(Builder $query): void
    {
        $query->where('state', CampaignStateEnum::Scheduled->value)
            ->whereNotNull('scheduled_at')
            ->where('scheduled_at', '<=', now());
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'filters' => 'array',
            'channels' => 'array',
            'content' => 'array',
            'category' => NotificationCategoryEnum::class,
            'audience' => CampaignAudienceEnum::class,
            'state' => CampaignStateEnum::class,
            'scheduled_at' => 'datetime',
            'sent_at' => 'datetime',
            'recipients_count' => 'integer',
            'sent_count' => 'integer',
            'failed_count' => 'integer',
        ];
    }
}
