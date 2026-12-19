<?php

// @formatter:off
// phpcs:ignoreFile
/**
 * A helper file for your Eloquent Models
 * Copy the phpDocs from this file to the correct Model,
 * And remove them from this file, to prevent double declarations.
 *
 * @author Barry vd. Heuvel <barryvdh@gmail.com>
 */


namespace App\Models{
/**
 * Singleton settings row driving the scheduled backup (read in
 * routes/foundation/console.php). Edit it through Settings › Backups, never as a
 * multi-row resource — use {@see self::current()} to fetch/create the row.
 *
 * @property int $id
 * @property bool $enabled
 * @property \App\Enums\BackupFrequency $frequency
 * @property string $time
 * @property int|null $day_of_week
 * @property int|null $day_of_month
 * @property int $keep_days
 * @property \Carbon\CarbonImmutable|null $created_at
 * @property \Carbon\CarbonImmutable|null $updated_at
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \OwenIt\Auditing\Models\Audit> $audits
 * @property-read int|null $audits_count
 * @method static \Illuminate\Database\Eloquent\Builder<static>|BackupSetting newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|BackupSetting newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|BackupSetting query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|BackupSetting whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|BackupSetting whereDayOfMonth($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|BackupSetting whereDayOfWeek($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|BackupSetting whereEnabled($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|BackupSetting whereFrequency($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|BackupSetting whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|BackupSetting whereKeepDays($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|BackupSetting whereTime($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|BackupSetting whereUpdatedAt($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	final class IdeHelperBackupSetting {}
}

namespace App\Models{
/**
 * One channel's outcome for one campaign. Split out of the campaign because a
 * multi-channel send has no single correct state: mail can succeed while push
 * fails. The `(campaign_id, channel)` unique key also makes a retry idempotent.
 *
 * No HasUuid: never route-bound, always reached through its campaign.
 *
 * @property int $id
 * @property int $campaign_id
 * @property \App\Enums\CampaignChannelEnum $channel
 * @property \App\Enums\CampaignStateEnum $state
 * @property int $reachable_count
 * @property int $sent_count
 * @property int $failed_count
 * @property int $pending_count
 * @property int|null $resume_after_id
 * @property string|null $failure_reason
 * @property \Carbon\CarbonImmutable|null $started_at
 * @property \Carbon\CarbonImmutable|null $completed_at
 * @property \Carbon\CarbonImmutable|null $created_at
 * @property \Carbon\CarbonImmutable|null $updated_at
 * @property-read \App\Models\NotificationCampaign|null $campaign
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CampaignChannelDelivery newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CampaignChannelDelivery newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CampaignChannelDelivery query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CampaignChannelDelivery whereCampaignId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CampaignChannelDelivery whereChannel($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CampaignChannelDelivery whereCompletedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CampaignChannelDelivery whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CampaignChannelDelivery whereFailedCount($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CampaignChannelDelivery whereFailureReason($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CampaignChannelDelivery whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CampaignChannelDelivery wherePendingCount($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CampaignChannelDelivery whereReachableCount($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CampaignChannelDelivery whereResumeAfterId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CampaignChannelDelivery whereSentCount($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CampaignChannelDelivery whereStartedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CampaignChannelDelivery whereState($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CampaignChannelDelivery whereUpdatedAt($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	final class IdeHelperCampaignChannelDelivery {}
}

namespace App\Models{
/**
 * A mobile-app account. Deliberately not a {@see User}: staff and customers are
 * different populations, and sharing a table would let a customer token reach a
 * staff route by construction.
 *
 * Not Auditable: the only secret column is `password`, and security events are
 * written explicitly through {@see \App\Support\Audit\SecurityAudit}.
 *
 * @property CarbonImmutable|null $email_verified_at
 * @property CarbonImmutable|null $erased_at
 * @property int $id
 * @property string $uuid
 * @property string $name
 * @property string $email
 * @property string $password
 * @property int $status 1: Active, 0: Disabled
 * @property string|null $locale
 * @property \Carbon\CarbonImmutable|null $created_at
 * @property \Carbon\CarbonImmutable|null $updated_at
 * @property \Carbon\CarbonImmutable|null $deleted_at
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\CustomerDevice> $devices
 * @property-read int|null $devices_count
 * @property-read \Illuminate\Notifications\DatabaseNotificationCollection<int, \Illuminate\Notifications\DatabaseNotification> $notifications
 * @property-read int|null $notifications_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \Laravel\Sanctum\PersonalAccessToken> $tokens
 * @property-read int|null $tokens_count
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Customer active()
 * @method static \Database\Factories\CustomerFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Customer firstUuid(string $uuid)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Customer newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Customer newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Customer onlyTrashed()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Customer query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Customer status(int $status = 0)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Customer whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Customer whereDeletedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Customer whereEmail($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Customer whereEmailVerifiedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Customer whereErasedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Customer whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Customer whereLocale($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Customer whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Customer wherePassword($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Customer whereStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Customer whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Customer whereUuid($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Customer withTrashed(bool $withTrashed = true)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Customer withoutTrashed()
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	final class IdeHelperCustomer {}
}

namespace App\Models{
/**
 * A push-capable install of the mobile app, identified across token refreshes by
 * `device_id`. The customer twin of {@see UserDevice}: same columns, same token
 * handling ({@see HasPushToken}), different owner.
 *
 * Not personal-data registered: {@see \App\Support\Privacy\CustomerEraser}
 * removes these rows itself, after unsubscribing them at FCM.
 *
 * @property CarbonImmutable|null $last_used_at
 * @property CarbonImmutable|null $token_refreshed_at
 * @property CarbonImmutable|null $failed_at
 * @property int $id
 * @property string $uuid
 * @property int $customer_id
 * @property string $device_id
 * @property string|null $token
 * @property string $token_hash
 * @property \App\Enums\DevicePlatformEnum $platform
 * @property string|null $app_version
 * @property string|null $device_name
 * @property string|null $device_model
 * @property string|null $os_version
 * @property string|null $browser
 * @property string|null $locale
 * @property string|null $timezone
 * @property string|null $ip_address
 * @property array<array-key, mixed>|null $topics
 * @property bool $push_enabled
 * @property string|null $failure_reason
 * @property int $status 1: Active, 0: Inactive
 * @property \Carbon\CarbonImmutable|null $created_at
 * @property \Carbon\CarbonImmutable|null $updated_at
 * @property-read \App\Models\Customer|null $customer
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerDevice active()
 * @method static \Database\Factories\CustomerDeviceFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerDevice firstUuid(string $uuid)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerDevice newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerDevice newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerDevice platform(array|string $platform)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerDevice pushable()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerDevice query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerDevice status(int $status = 0)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerDevice whereAppVersion($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerDevice whereBrowser($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerDevice whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerDevice whereCustomerId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerDevice whereDeviceId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerDevice whereDeviceModel($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerDevice whereDeviceName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerDevice whereFailedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerDevice whereFailureReason($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerDevice whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerDevice whereIpAddress($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerDevice whereLastUsedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerDevice whereLocale($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerDevice whereOsVersion($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerDevice wherePlatform($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerDevice wherePushEnabled($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerDevice whereStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerDevice whereTimezone($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerDevice whereToken($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerDevice whereTokenHash($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerDevice whereTokenRefreshedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerDevice whereTopics($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerDevice whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerDevice whereUuid($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	final class IdeHelperCustomerDevice {}
}

namespace App\Models{
/**
 * A customer's stance on one (channel, category) pair. Rows exist only once the
 * customer has touched that pair; a missing row means the default in
 * `campaigns.customer_defaults`, which is off for marketing.
 *
 * @property int $id
 * @property int $customer_id
 * @property \App\Enums\CampaignChannelEnum $channel
 * @property \App\Enums\NotificationCategoryEnum $category
 * @property bool $enabled
 * @property \Illuminate\Support\Carbon $changed_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \App\Models\Customer $customer
 * @method static \Database\Factories\CustomerNotificationPreferenceFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerNotificationPreference newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerNotificationPreference newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerNotificationPreference query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerNotificationPreference whereCategory($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerNotificationPreference whereChangedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerNotificationPreference whereChannel($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerNotificationPreference whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerNotificationPreference whereCustomerId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerNotificationPreference whereEnabled($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerNotificationPreference whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerNotificationPreference whereUpdatedAt($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	final class IdeHelperCustomerNotificationPreference {}
}

namespace App\Models{
/**
 * A customer's request to be erased, waiting for an operator.
 *
 * @property CarbonImmutable $requested_at
 * @property CarbonImmutable|null $processed_at
 * @property int $id
 * @property int $customer_id
 * @property \App\Enums\ErasureRequestStatusEnum $status
 * @property-read \App\Models\Customer|null $customer
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerErasureRequest newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerErasureRequest newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerErasureRequest pending()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerErasureRequest query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerErasureRequest whereCustomerId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerErasureRequest whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerErasureRequest whereProcessedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerErasureRequest whereRequestedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerErasureRequest whereStatus($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	final class IdeHelperCustomerErasureRequest {}
}

namespace App\Models\Demo{
/**
 * @property int $id
 * @property string $uuid
 * @property string $title
 * @property string|null $subtitle
 * @property string|null $image_url
 * @property string|null $link_url
 * @property int $position
 * @property bool $is_active
 * @property \Carbon\CarbonImmutable|null $created_at
 * @property \Carbon\CarbonImmutable|null $updated_at
 * @method static \Database\Factories\Demo\DemoBannerFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoBanner firstUuid(string $uuid)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoBanner newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoBanner newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoBanner query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoBanner whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoBanner whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoBanner whereImageUrl($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoBanner whereIsActive($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoBanner whereLinkUrl($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoBanner wherePosition($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoBanner whereSubtitle($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoBanner whereTitle($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoBanner whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoBanner whereUuid($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	final class IdeHelperDemoBanner {}
}

namespace App\Models\Demo{
/**
 * A message a customer wrote to support. Free text about a named person, so it
 * is registered as a customer data source and removed on erasure.
 *
 * @property int $id
 * @property string $uuid
 * @property int $customer_id
 * @property string $subject
 * @property string $message
 * @property \Carbon\CarbonImmutable|null $created_at
 * @property \Carbon\CarbonImmutable|null $updated_at
 * @property-read \App\Models\Customer|null $customer
 * @method static \Database\Factories\Demo\DemoContactMessageFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoContactMessage firstUuid(string $uuid)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoContactMessage newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoContactMessage newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoContactMessage query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoContactMessage whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoContactMessage whereCustomerId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoContactMessage whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoContactMessage whereMessage($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoContactMessage whereSubject($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoContactMessage whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoContactMessage whereUuid($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	final class IdeHelperDemoContactMessage {}
}

namespace App\Models\Demo{
/**
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string $dial_code
 * @property \Carbon\CarbonImmutable|null $created_at
 * @property \Carbon\CarbonImmutable|null $updated_at
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoCountry newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoCountry newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoCountry query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoCountry whereCode($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoCountry whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoCountry whereDialCode($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoCountry whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoCountry whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoCountry whereUpdatedAt($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	final class IdeHelperDemoCountry {}
}

namespace App\Models\Demo{
/**
 * Demo-only extras for a customer: a verified phone number and an avatar.
 *
 * Registered as a customer data source, so erasing the customer removes the
 * number and the file too.
 *
 * @property CarbonImmutable|null $phone_verified_at
 * @property int $id
 * @property int $customer_id
 * @property string|null $phone
 * @property string|null $avatar_path
 * @property \Carbon\CarbonImmutable|null $created_at
 * @property \Carbon\CarbonImmutable|null $updated_at
 * @property-read \App\Models\Customer|null $customer
 * @method static \Database\Factories\Demo\DemoCustomerProfileFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoCustomerProfile newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoCustomerProfile newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoCustomerProfile query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoCustomerProfile whereAvatarPath($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoCustomerProfile whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoCustomerProfile whereCustomerId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoCustomerProfile whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoCustomerProfile wherePhone($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoCustomerProfile wherePhoneVerifiedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoCustomerProfile whereUpdatedAt($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	final class IdeHelperDemoCustomerProfile {}
}

namespace App\Models\Demo{
/**
 * @property int $id
 * @property string $uuid
 * @property string $category
 * @property string $title
 * @property string $body
 * @property int $position
 * @property bool $is_active
 * @property \Carbon\CarbonImmutable|null $created_at
 * @property \Carbon\CarbonImmutable|null $updated_at
 * @method static \Database\Factories\Demo\DemoHelpArticleFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoHelpArticle firstUuid(string $uuid)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoHelpArticle newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoHelpArticle newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoHelpArticle query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoHelpArticle whereBody($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoHelpArticle whereCategory($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoHelpArticle whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoHelpArticle whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoHelpArticle whereIsActive($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoHelpArticle wherePosition($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoHelpArticle whereTitle($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoHelpArticle whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoHelpArticle whereUuid($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	final class IdeHelperDemoHelpArticle {}
}

namespace App\Models\Demo{
/**
 * A customer's note. `version` starts at 1 and rises by one on every accepted
 * update, so a client holding an older copy can be told it lost the race.
 *
 * Free text written by a person, so it is a customer data source.
 *
 * @property int $id
 * @property string $uuid
 * @property int $customer_id
 * @property string $title
 * @property string $body
 * @property int $version
 * @property \Carbon\CarbonImmutable|null $created_at
 * @property \Carbon\CarbonImmutable|null $updated_at
 * @property-read \App\Models\Customer|null $customer
 * @method static \Database\Factories\Demo\DemoNoteFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoNote firstUuid(string $uuid)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoNote newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoNote newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoNote query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoNote whereBody($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoNote whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoNote whereCustomerId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoNote whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoNote whereTitle($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoNote whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoNote whereUuid($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoNote whereVersion($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	final class IdeHelperDemoNote {}
}

namespace App\Models\Demo{
/**
 * @property int $id
 * @property string $uuid
 * @property string $title
 * @property string $body
 * @property string|null $image_url
 * @property int $position
 * @property \Carbon\CarbonImmutable|null $created_at
 * @property \Carbon\CarbonImmutable|null $updated_at
 * @method static \Database\Factories\Demo\DemoOnboardingSlideFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoOnboardingSlide firstUuid(string $uuid)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoOnboardingSlide newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoOnboardingSlide newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoOnboardingSlide query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoOnboardingSlide whereBody($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoOnboardingSlide whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoOnboardingSlide whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoOnboardingSlide whereImageUrl($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoOnboardingSlide wherePosition($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoOnboardingSlide whereTitle($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoOnboardingSlide whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DemoOnboardingSlide whereUuid($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	final class IdeHelperDemoOnboardingSlide {}
}

namespace App\Models{
/**
 * A table export built in the background. The file is a complete copy of what
 * the requester was allowed to read, so it is private, owner-only and short-lived.
 *
 * @property ExportStatus $status
 * @property array{filter?: array<string, mixed>, sort?: string|null} $filters
 * @property string|null $path
 * @property int $id
 * @property string $uuid
 * @property int $user_id
 * @property int|null $impersonator_id
 * @property string $key
 * @property string $format
 * @property int|null $rows
 * @property string $disk
 * @property \Carbon\CarbonImmutable|null $expires_at
 * @property \Carbon\CarbonImmutable|null $created_at
 * @property \Carbon\CarbonImmutable|null $updated_at
 * @property-read \App\Models\User|null $user
 * @method static \Database\Factories\DataExportFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DataExport firstUuid(string $uuid)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DataExport newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DataExport newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DataExport query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DataExport visibleTo(\App\Models\User $user, string|int|null $impersonatorId)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DataExport whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DataExport whereDisk($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DataExport whereExpiresAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DataExport whereFilters($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DataExport whereFormat($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DataExport whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DataExport whereImpersonatorId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DataExport whereKey($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DataExport wherePath($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DataExport whereRows($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DataExport whereStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DataExport whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DataExport whereUserId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|DataExport whereUuid($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	final class IdeHelperDataExport {}
}

namespace App\Models{
/**
 * A form the user started and did not finish, held server-side so it survives the
 * tab closing and can be answered by an access request after erasure.
 *
 * @property array<string, mixed> $payload
 * @property int $id
 * @property string $uuid
 * @property int $user_id
 * @property string $form_key
 * @property \Carbon\CarbonImmutable|null $created_at
 * @property \Carbon\CarbonImmutable|null $updated_at
 * @property-read \App\Models\User|null $user
 * @method static \Database\Factories\DraftFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Draft firstUuid(string $uuid)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Draft newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Draft newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Draft query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Draft whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Draft whereFormKey($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Draft whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Draft wherePayload($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Draft whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Draft whereUserId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Draft whereUuid($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	final class IdeHelperDraft {}
}

namespace App\Models{
/**
 * One push send: its content, audience, and outcome. Uses `state`
 * ({@see CampaignStateEnum}) for its lifecycle rather than the HasStatus trait.
 *
 * @property int $id
 * @property string $uuid
 * @property string $title
 * @property string $body
 * @property array<array-key, mixed> $channels
 * @property array<array-key, mixed>|null $content
 * @property string|null $sms_estimate
 * @property \App\Enums\NotificationCategoryEnum $category
 * @property \App\Enums\CampaignAudienceEnum $audience
 * @property array<array-key, mixed>|null $filters
 * @property string|null $topic
 * @property \App\Enums\CampaignStateEnum $state
 * @property \Carbon\CarbonImmutable|null $scheduled_at
 * @property \Carbon\CarbonImmutable|null $sent_at
 * @property string|null $failure_reason
 * @property int $recipients_count
 * @property int $sent_count
 * @property int $failed_count
 * @property int $created_by
 * @property \Carbon\CarbonImmutable|null $created_at
 * @property \Carbon\CarbonImmutable|null $updated_at
 * @property \Carbon\CarbonImmutable|null $deleted_at
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \OwenIt\Auditing\Models\Audit> $audits
 * @property-read int|null $audits_count
 * @property-read \App\Models\User|null $creator
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\CampaignChannelDelivery> $deliveries
 * @property-read int|null $deliveries_count
 * @method static \Illuminate\Database\Eloquent\Builder<static>|NotificationCampaign due()
 * @method static \Database\Factories\NotificationCampaignFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|NotificationCampaign firstUuid(string $uuid)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|NotificationCampaign newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|NotificationCampaign newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|NotificationCampaign onlyTrashed()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|NotificationCampaign query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|NotificationCampaign whereAudience($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|NotificationCampaign whereBody($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|NotificationCampaign whereCategory($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|NotificationCampaign whereChannels($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|NotificationCampaign whereContent($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|NotificationCampaign whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|NotificationCampaign whereCreatedBy($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|NotificationCampaign whereDeletedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|NotificationCampaign whereFailedCount($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|NotificationCampaign whereFailureReason($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|NotificationCampaign whereFilters($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|NotificationCampaign whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|NotificationCampaign whereRecipientsCount($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|NotificationCampaign whereScheduledAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|NotificationCampaign whereSentAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|NotificationCampaign whereSentCount($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|NotificationCampaign whereSmsEstimate($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|NotificationCampaign whereState($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|NotificationCampaign whereTitle($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|NotificationCampaign whereTopic($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|NotificationCampaign whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|NotificationCampaign whereUuid($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|NotificationCampaign withTrashed(bool $withTrashed = true)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|NotificationCampaign withoutTrashed()
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	final class IdeHelperNotificationCampaign {}
}

namespace App\Models{
/**
 * A code that was sent to a destination. The table holds HMACs only (see
 * {@see self::hash()}), so reading it never yields a usable code or an address.
 *
 * @property \App\Enums\OtpChannelEnum $channel
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OneTimeCode newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OneTimeCode newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|OneTimeCode query()
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	final class IdeHelperOneTimeCode {}
}

namespace App\Models{
/**
 * @property CarbonImmutable|null $available_on
 * @property int $id
 * @property string $uuid
 * @property string $name
 * @property string $type
 * @property string $category
 * @property string|null $image
 * @property string|null $thumbnail
 * @property numeric $litres
 * @property string|null $description
 * @property string|null $long_description
 * @property int $position
 * @property int $status 1: Active, 0: Inactive
 * @property \Carbon\CarbonImmutable|null $created_at
 * @property \Carbon\CarbonImmutable|null $updated_at
 * @property \Carbon\CarbonImmutable|null $deleted_at
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \OwenIt\Auditing\Models\Audit> $audits
 * @property-read int|null $audits_count
 * @property-read string|null $image_url
 * @property-read string|null $thumbnail_url
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Product active()
 * @method static \Database\Factories\ProductFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Product firstUuid(string $uuid)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Product newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Product newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Product onlyTrashed()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Product query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Product status(int $status = 0)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Product whereAvailableOn($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Product whereCategory($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Product whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Product whereDeletedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Product whereDescription($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Product whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Product whereImage($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Product whereLitres($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Product whereLongDescription($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Product whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Product wherePosition($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Product whereStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Product whereThumbnail($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Product whereType($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Product whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Product whereUuid($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Product withTrashed(bool $withTrashed = true)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Product withoutTrashed()
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	final class IdeHelperProduct {}
}

namespace App\Models{
/**
 * Application role model. Extends Spatie's role with a public `uuid` so routes
 * expose the uuid (via {@see HasUuid::getRouteKeyName()}) instead of the raw id,
 * a `panel` the role belongs to, and a `can_delegate` flag controlling whether
 * holders may manage roles/users within their panel.
 *
 * Auditable, so renames and `level` changes are recorded. The permission grants
 * themselves are pivot writes that fire no model events — those are audited
 * separately by {@see \App\Listeners\LogPrivilegeChange}.
 *
 * @property int $id
 * @property string|null $uuid
 * @property string $name
 * @property string $guard_name
 * @property \App\Contracts\Panel|null $panel
 * @property bool $can_delegate
 * @property int $level
 * @property \Carbon\CarbonImmutable|null $created_at
 * @property \Carbon\CarbonImmutable|null $updated_at
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \OwenIt\Auditing\Models\Audit> $audits
 * @property-read int|null $audits_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \Spatie\Permission\Models\Permission> $permissions
 * @property-read int|null $permissions_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\User> $users
 * @property-read int|null $users_count
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Role firstUuid(string $uuid)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Role forPanel(?\App\Contracts\Panel $panel)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Role newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Role newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Role notSystem()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Role permission($permissions, bool $without = false)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Role query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Role whereCanDelegate($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Role whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Role whereGuardName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Role whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Role whereLevel($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Role whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Role wherePanel($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Role whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Role whereUuid($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Role withoutPermission($permissions)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	final class IdeHelperRole {}
}

namespace App\Models{
/**
 * A table's filter, tab, sort and layout under a name, owned by one user and
 * optionally shared with everyone in the owner's panel.
 *
 * @property array<string, mixed> $state
 * @property int $id
 * @property string $uuid
 * @property int $user_id
 * @property string $panel
 * @property string $table_key
 * @property string $name
 * @property bool $is_shared
 * @property \Carbon\CarbonImmutable|null $created_at
 * @property \Carbon\CarbonImmutable|null $updated_at
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \OwenIt\Auditing\Models\Audit> $audits
 * @property-read int|null $audits_count
 * @property-read \App\Models\User|null $user
 * @method static \Database\Factories\SavedTableViewFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SavedTableView firstUuid(string $uuid)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SavedTableView newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SavedTableView newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SavedTableView query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SavedTableView whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SavedTableView whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SavedTableView whereIsShared($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SavedTableView whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SavedTableView wherePanel($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SavedTableView whereState($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SavedTableView whereTableKey($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SavedTableView whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SavedTableView whereUserId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SavedTableView whereUuid($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	final class IdeHelperSavedTableView {}
}

namespace App\Models{
/**
 * A file that has been promoted out of staging into permanent storage.
 *
 * It exists to answer one question the filesystem cannot: WHO put this file
 * there. Editor HTML is author-controlled, so when an image disappears from a
 * body we must know whether the acting user is entitled to delete it — see
 * {@see \App\Helpers\FileHelper::deleteRemovedPromotedImages()}.
 *
 * @property string $reference The canonical `disk:path` reference.
 * @property string $type
 * @property int|null $user_id
 * @property int $id
 * @property \Carbon\CarbonImmutable|null $created_at
 * @property \Carbon\CarbonImmutable|null $updated_at
 * @property-read \App\Models\User|null $user
 * @method static \Database\Factories\StoredUploadFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StoredUpload newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StoredUpload newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StoredUpload query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StoredUpload whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StoredUpload whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StoredUpload whereReference($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StoredUpload whereType($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StoredUpload whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StoredUpload whereUserId($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	final class IdeHelperStoredUpload {}
}

namespace App\Models{
/**
 * A file that has been uploaded to the temporary directory but is not yet
 * linked to a permanent record. Promoted on form submission, or pruned after
 * 24 hours by {@see \App\Console\Commands\PruneTemporaryFiles}.
 *
 * @property int|null $user_id
 * @property string $folder
 * @property string $filename
 * @property int $id
 * @property \Carbon\CarbonImmutable|null $created_at
 * @property \Carbon\CarbonImmutable|null $updated_at
 * @method static \Database\Factories\TemporaryFileFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|TemporaryFile newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|TemporaryFile newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|TemporaryFile query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|TemporaryFile whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|TemporaryFile whereFilename($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|TemporaryFile whereFolder($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|TemporaryFile whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|TemporaryFile whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|TemporaryFile whereUserId($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	final class IdeHelperTemporaryFile {}
}

namespace App\Models{
/**
 * @property int $id
 * @property string $uuid
 * @property string $name
 * @property string $email
 * @property string $locale
 * @property \Carbon\CarbonImmutable|null $email_verified_at
 * @property string $password
 * @property string|null $remember_token
 * @property int $status 1: Active, 0: Inactive
 * @property \Carbon\CarbonImmutable|null $created_at
 * @property \Carbon\CarbonImmutable|null $updated_at
 * @property \Carbon\CarbonImmutable|null $deleted_at
 * @property \Carbon\CarbonImmutable|null $erased_at
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \OwenIt\Auditing\Models\Audit> $audits
 * @property-read int|null $audits_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\UserDevice> $devices
 * @property-read int|null $devices_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\UserNotificationPreference> $notificationPreferences
 * @property-read int|null $notification_preferences_count
 * @property-read \Illuminate\Notifications\DatabaseNotificationCollection<int, \Illuminate\Notifications\DatabaseNotification> $notifications
 * @property-read int|null $notifications_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \Spatie\Permission\Models\Permission> $permissions
 * @property-read int|null $permissions_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Role> $roles
 * @property-read int|null $roles_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \Spatie\Permission\Models\Permission> $teams
 * @property-read int|null $teams_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \Laravel\Sanctum\PersonalAccessToken> $tokens
 * @property-read int|null $tokens_count
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User acceptsNotification(\App\Enums\CampaignChannelEnum $channel, \App\Enums\NotificationCategoryEnum $category)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User active()
 * @method static \Database\Factories\UserFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User firstUuid(string $uuid)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User onlyTrashed()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User permission($permissions, bool $without = false)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User role($roles, ?string $guard = null, bool $without = false)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User status(int $status = 0)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User team($teams, bool $without = false)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User visibleTo(\self $actor)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereDeletedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereEmail($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereEmailVerifiedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereErasedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereLocale($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User wherePassword($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereRememberToken($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereUuid($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User withTrashed(bool $withTrashed = true)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User withoutPermission($permissions)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User withoutRole($roles, ?string $guard = null)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User withoutTeam($teams)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User withoutTrashed()
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	final class IdeHelperUser {}
}

namespace App\Models{
/**
 * A push-capable client (browser profile or native app install), identified
 * across token refreshes by `device_id`.
 *
 * No SoftDeletes: a trashed row would keep its `token_hash` occupying the unique
 * index, so re-registering the same browser would collide with an invisible row.
 * Not Auditable: registrations and heartbeats churn far too often.
 *
 * Token hashing, `pushable()` and `markFailed()` live in {@see HasPushToken},
 * shared with {@see CustomerDevice}.
 *
 * @property int $id
 * @property string $uuid
 * @property int $user_id
 * @property string $device_id
 * @property string|null $token
 * @property string $token_hash
 * @property \App\Enums\DevicePlatformEnum $platform
 * @property string|null $app_version
 * @property string|null $device_name
 * @property string|null $device_model
 * @property string|null $os_version
 * @property string|null $browser
 * @property string|null $locale
 * @property string|null $timezone
 * @property string|null $ip_address
 * @property array<array-key, mixed>|null $topics
 * @property bool $push_enabled
 * @property \Carbon\CarbonImmutable|null $last_used_at
 * @property \Carbon\CarbonImmutable|null $token_refreshed_at
 * @property \Carbon\CarbonImmutable|null $failed_at
 * @property string|null $failure_reason
 * @property int $status 1: Active, 0: Inactive
 * @property \Carbon\CarbonImmutable|null $created_at
 * @property \Carbon\CarbonImmutable|null $updated_at
 * @property-read \App\Models\User|null $user
 * @method static \Illuminate\Database\Eloquent\Builder<static>|UserDevice active()
 * @method static \Database\Factories\UserDeviceFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|UserDevice firstUuid(string $uuid)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|UserDevice newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|UserDevice newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|UserDevice platform(array|string $platform)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|UserDevice pushable()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|UserDevice query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|UserDevice status(int $status = 0)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|UserDevice whereAppVersion($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|UserDevice whereBrowser($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|UserDevice whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|UserDevice whereDeviceId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|UserDevice whereDeviceModel($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|UserDevice whereDeviceName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|UserDevice whereFailedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|UserDevice whereFailureReason($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|UserDevice whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|UserDevice whereIpAddress($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|UserDevice whereLastUsedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|UserDevice whereLocale($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|UserDevice whereOsVersion($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|UserDevice wherePlatform($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|UserDevice wherePushEnabled($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|UserDevice whereStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|UserDevice whereTimezone($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|UserDevice whereToken($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|UserDevice whereTokenHash($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|UserDevice whereTokenRefreshedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|UserDevice whereTopics($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|UserDevice whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|UserDevice whereUserId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|UserDevice whereUuid($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	final class IdeHelperUserDevice {}
}

namespace App\Models{
/**
 * A user's stance on one (channel, category) pair. Rows exist only once a user
 * has touched that pair — a missing row means subscribed — so nothing needs
 * seeding when a user signs up or a channel is added.
 *
 * @property int $id
 * @property int $user_id
 * @property \App\Enums\CampaignChannelEnum $channel
 * @property \App\Enums\NotificationCategoryEnum $category
 * @property \Carbon\CarbonImmutable|null $opted_out_at
 * @property \Carbon\CarbonImmutable|null $created_at
 * @property \Carbon\CarbonImmutable|null $updated_at
 * @property-read \App\Models\User|null $user
 * @method static \Illuminate\Database\Eloquent\Builder<static>|UserNotificationPreference newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|UserNotificationPreference newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|UserNotificationPreference query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|UserNotificationPreference whereCategory($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|UserNotificationPreference whereChannel($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|UserNotificationPreference whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|UserNotificationPreference whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|UserNotificationPreference whereOptedOutAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|UserNotificationPreference whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|UserNotificationPreference whereUserId($value)
 * @mixin \Eloquent
 */
	#[\AllowDynamicProperties]
	final class IdeHelperUserNotificationPreference {}
}

