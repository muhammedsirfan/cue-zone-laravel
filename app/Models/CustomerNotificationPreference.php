<?php

declare(strict_types=1);

namespace App\Models;

use App\Contracts\ErasesCustomerData;
use App\Enums\CampaignChannelEnum;
use App\Enums\NotificationCategoryEnum;
use Database\Factories\CustomerNotificationPreferenceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A customer's stance on one (channel, category) pair. Rows exist only once the
 * customer has touched that pair; a missing row means the default in
 * `campaigns.customer_defaults`, which is off for marketing.
 *
 * @mixin IdeHelperCustomerNotificationPreference
 */
#[Fillable([
    'customer_id',
    'channel',
    'category',
    'enabled',
    'changed_at',
])]
final class CustomerNotificationPreference extends Model implements ErasesCustomerData
{
    /** @use HasFactory<CustomerNotificationPreferenceFactory> */
    use HasFactory;

    public static function customerDataLabel(): string
    {
        return 'notification_preferences';
    }

    public static function countCustomerData(Customer $customer): int
    {
        return self::query()->where('customer_id', $customer->getKey())->count();
    }

    public static function eraseCustomerData(Customer $customer): int
    {
        return self::query()->where('customer_id', $customer->getKey())->delete();
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    protected static function newFactory(): CustomerNotificationPreferenceFactory
    {
        return CustomerNotificationPreferenceFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'channel' => CampaignChannelEnum::class,
            'category' => NotificationCategoryEnum::class,
            'enabled' => 'boolean',
            'changed_at' => 'datetime',
        ];
    }
}
