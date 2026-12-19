<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\CampaignChannelEnum;
use App\Enums\NotificationCategoryEnum;
use App\Models\Customer;
use App\Models\CustomerNotificationPreference;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CustomerNotificationPreference>
 */
final class CustomerNotificationPreferenceFactory extends Factory
{
    protected $model = CustomerNotificationPreference::class;

    /** @return array<model-property<CustomerNotificationPreference>, mixed> */
    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'channel' => CampaignChannelEnum::Fcm,
            'category' => NotificationCategoryEnum::Marketing,
            'enabled' => true,
            'changed_at' => now(),
        ];
    }

    public function disabled(): static
    {
        return $this->state(fn (): array => ['enabled' => false]);
    }
}
