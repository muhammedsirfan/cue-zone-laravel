<?php

return [
    'key' => env('GEMINI_API_KEY'),
    'chat' => env('GEMINI_CHAT_MODEL', 'gemini-3.5-flash-lite'),
    'live' => env('GEMINI_LIVE_MODEL', 'gemini-4-live'),
];
