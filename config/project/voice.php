<?php

declare(strict_types=1);

use App\Support\Voice\FakeVoiceDriver;
use App\Support\Voice\LogVoiceDriver;
use App\Support\Voice\OffVoiceDriver;

return [

    /*
    |--------------------------------------------------------------------------
    | Voice-agent driver (SRS FR-AI-10)
    |--------------------------------------------------------------------------
    |
    | The key of `drivers` that App\Contracts\VoiceAgentDriver resolves to.
    | `off` keeps AI voice switched off; `log` lets the screens be clicked
    | through locally; `fake` is for tests. The managed platform chosen for
    | Phase 7 is added here as one more entry.
    |
    */

    'driver' => env('VOICE_DRIVER', 'off'),

    'drivers' => [
        'off' => OffVoiceDriver::class,
        'log' => LogVoiceDriver::class,
        'fake' => FakeVoiceDriver::class,
    ],

];
