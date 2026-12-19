<?php

declare(strict_types=1);

namespace App\Models;

use App\Contracts\ErasesPersonalData;
use App\Contracts\ExportsPersonalData;
use App\Enums\CampaignChannelEnum;
use App\Enums\ErasureTier;
use App\Enums\NotificationCategoryEnum;
use App\Traits\HasPersonalData;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A user's stance on one (channel, category) pair. Rows exist only once a user
 * has touched that pair — a missing row means subscribed — so nothing needs
 * seeding when a user signs up or a channel is added.
 *
 * @mixin IdeHelperUserNotificationPreference
 */
#[Fillable([
    'user_id',
    'channel',
    'category',
    'opted_out_at',
])]
final class UserNotificationPreference extends Model implements ErasesPersonalData, ExportsPersonalData
{
    use HasPersonalData;

    /**
     * Identity, not Operational.
     *
     * A missing row means SUBSCRIBED, so deleting these on the 90-day operational
     * clock silently flips a withdrawn consent back to opted-in — and destroys the
     * `opted_out_at` timestamp the migration keeps specifically as proof of when
     * it was withdrawn. That proof has to outlive the telemetry.
     */
    public static function erasureTier(): ErasureTier
    {
        return ErasureTier::Identity;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isOptedOut(): bool
    {
        return $this->opted_out_at !== null;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'channel' => CampaignChannelEnum::class,
            'category' => NotificationCategoryEnum::class,
            'opted_out_at' => 'datetime',
        ];
    }
}
