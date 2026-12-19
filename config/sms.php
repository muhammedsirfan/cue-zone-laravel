<?php

declare(strict_types=1);

use App\Support\Sms\FakeSmsTransport;
use App\Support\Sms\LogSmsTransport;
use App\Support\Sms\NullSmsTransport;

return [

    /*
    |--------------------------------------------------------------------------
    | SMS Driver
    |--------------------------------------------------------------------------
    |
    | The key of `drivers` that App\Contracts\SmsTransport resolves to. `log`
    | writes a masked line to the log and `fake` records messages for tests;
    | ProductionConfigCheck refuses both in production. `none` sends nothing
    | and fails every send, for a project that sends no SMS.
    |
    */

    'driver' => env('SMS_DRIVER', 'none'),

    /*
    |--------------------------------------------------------------------------
    | SMS Drivers
    |--------------------------------------------------------------------------
    |
    | Driver name => App\Contracts\SmsTransport class. A project adds its real
    | gateway in `config/project/integrations.php` under `sms.drivers`, which
    | App\Support\ProjectConfig folds in at boot.
    |
    */

    'drivers' => [
        'log' => LogSmsTransport::class,
        'fake' => FakeSmsTransport::class,
        'none' => NullSmsTransport::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Daily Caps
    |--------------------------------------------------------------------------
    |
    | Both count per business day in `app.display_timezone`. A campaign SMS over
    | either cap is refused, not delayed. `daily_cap_per_number` limits texts
    | to one phone number; `campaign_daily_cap` limits the segments all
    | campaign texts may use in a day; 0 turns it off, which
    | ProductionConfigCheck refuses once customers have phone numbers.
    |
    */

    'daily_cap_per_number' => (int) env('SMS_DAILY_CAP_PER_NUMBER', 3),

    'campaign_daily_cap' => (int) env('SMS_CAMPAIGN_DAILY_CAP', 5000),

    /*
    |--------------------------------------------------------------------------
    | Campaign Chunk Size
    |--------------------------------------------------------------------------
    |
    | Customers read from the database per query while a campaign is texted, so
    | a large audience is never loaded at once. The resume cursor is saved per
    | customer, not per chunk, so the size never changes who gets a text.
    |
    */

    'campaign_chunk_size' => (int) env('SMS_CAMPAIGN_CHUNK_SIZE', 200),

];
