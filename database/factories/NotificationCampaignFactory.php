<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\CampaignAudienceEnum;
use App\Enums\CampaignChannelEnum;
use App\Enums\CampaignStateEnum;
use App\Enums\NotificationCategoryEnum;
use App\Models\NotificationCampaign;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<NotificationCampaign>
 */
final class NotificationCampaignFactory extends Factory
{
    protected $model = NotificationCampaign::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => fake()->sentence(4),
            'body' => fake()->sentence(12),
            'channels' => [CampaignChannelEnum::Fcm->value],
            'category' => NotificationCategoryEnum::Marketing,
            'audience' => CampaignAudienceEnum::Filters,
            'filters' => ['audience' => CampaignAudienceEnum::Filters->value],
            'state' => CampaignStateEnum::Draft,
            // A super-admin, because that is who a campaign's author is in
            // practice — somebody who reached the module through a panel. A
            // role-less author has no panel, and an audience is now scoped to
            // the author's panel or to nobody; the unscoped reach these tests
            // assume is the super-admin's, not an accident of having no role.
            'created_by' => User::factory()->superAdmin(),
        ];
    }

    public function scheduled(?string $at = null): self
    {
        return $this->state(fn (): array => [
            'state' => CampaignStateEnum::Scheduled,
            'scheduled_at' => $at ?? now()->addHour(),
        ]);
    }

    public function due(): self
    {
        return $this->state(fn (): array => [
            'state' => CampaignStateEnum::Scheduled,
            'scheduled_at' => now()->subMinute(),
        ]);
    }

    public function sent(): self
    {
        return $this->state(fn (): array => [
            'state' => CampaignStateEnum::Sent,
            'sent_at' => now(),
            'recipients_count' => 5,
            'sent_count' => 8,
        ]);
    }

    /**
     * @param  array<int, CampaignChannelEnum>  $channels
     */
    public function channels(array $channels): self
    {
        return $this->state(fn (): array => [
            'channels' => array_column($channels, 'value'),
            // Email needs its own subject and body; push renders from the
            // shared message alone.
            'content' => in_array(CampaignChannelEnum::Mail, $channels, true)
                ? ['mail' => ['subject' => fake()->sentence(4), 'html' => '<p>'.fake()->sentence(10).'</p>']]
                : [],
        ]);
    }

    public function category(NotificationCategoryEnum $category): self
    {
        return $this->state(fn (): array => ['category' => $category]);
    }

    public function failed(): self
    {
        return $this->state(fn (): array => [
            'state' => CampaignStateEnum::Failed,
            'failure_reason' => 'Firebase credentials are not configured.',
        ]);
    }

    public function topic(string $topic = 'announcements'): self
    {
        return $this->state(fn (): array => [
            'audience' => CampaignAudienceEnum::Topic,
            'topic' => $topic,
            'filters' => ['audience' => CampaignAudienceEnum::Topic->value, 'topic' => $topic],
        ]);
    }
}
