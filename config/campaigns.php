<?php

declare(strict_types=1);

use App\Enums\CampaignChannelEnum;
use App\Enums\NotificationCategoryEnum;
use App\Support\Notifications\Channels\DatabaseCampaignChannel;
use App\Support\Notifications\Channels\FcmCampaignChannel;
use App\Support\Notifications\Channels\MailCampaignChannel;
use App\Support\Notifications\Channels\SmsCampaignChannel;

return [

    /*
    |--------------------------------------------------------------------------
    | Delivery Channels
    |--------------------------------------------------------------------------
    |
    | Maps a CampaignChannelEnum case to the class that delivers it. Classes are
    | resolved from the container, so an implementation may take its own
    | dependencies.
    |
    | A project adds a channel in `config/project/campaigns.php`; entries there
    | are merged over these at boot by App\Support\ProjectConfig. Adding one
    | needs no schema change.
    |
    */

    'channels' => [
        CampaignChannelEnum::Fcm->value => FcmCampaignChannel::class,
        CampaignChannelEnum::Mail->value => MailCampaignChannel::class,
        CampaignChannelEnum::Database->value => DatabaseCampaignChannel::class,
        CampaignChannelEnum::Sms->value => SmsCampaignChannel::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Customer Notification Defaults
    |--------------------------------------------------------------------------
    |
    | Whether a customer who has never touched a (channel, category) switch is
    | subscribed. Marketing is opt-in: it is off until the customer says yes.
    | Security is always on and cannot be switched off, whatever this says.
    |
    | A project overrides a value in `config/project/campaigns.php`.
    |
    */

    'customer_defaults' => [
        NotificationCategoryEnum::Security->value => true,
        NotificationCategoryEnum::Service->value => true,
        NotificationCategoryEnum::Account->value => true,
        NotificationCategoryEnum::Marketing->value => false,
    ],

    /*
    |--------------------------------------------------------------------------
    | SMS Campaigns
    |--------------------------------------------------------------------------
    |
    | Whether marketing texts end with the opt-out line `api.sms_opt_out`. The
    | caps live in `config/sms.php`.
    |
    */

    'sms' => [
        'opt_out_line' => (bool) env('CAMPAIGN_SMS_OPT_OUT_LINE', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | In-app Links
    |--------------------------------------------------------------------------
    |
    | A campaign's push action URL or in-app link may be a path inside the app
    | (`/orders/12`), a deep link in one of the app's own schemes
    | (`CAMPAIGN_APP_LINK_SCHEMES`, e.g. `myapp` for `myapp://orders/12`; none by
    | default), or an https link whose host is listed in `CAMPAIGN_APP_LINK_HOSTS`. Anything else is refused, so an
    | operator cannot send customers to an arbitrary site from a trusted sender.
    | Comma separated in the environment.
    |
    */

    'app_link_schemes' => array_values(array_filter(array_map(
        trim(...),
        explode(',', (string) env('CAMPAIGN_APP_LINK_SCHEMES', '')),
    ))),

    'app_link_hosts' => array_values(array_filter(array_map(
        trim(...),
        explode(',', (string) env('CAMPAIGN_APP_LINK_HOSTS', '')),
    ))),

];
