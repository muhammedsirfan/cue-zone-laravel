<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Push Notifications (FCM)
    |--------------------------------------------------------------------------
    |
    | Master switch for outbound push. Off by default so a fresh clone boots
    | without Firebase credentials: sends short-circuit instead of throwing.
    |
    */

    'enabled' => env('PUSH_ENABLED', false),

    /*
    | Tokens per chunk. sendMulticast() sends one HTTP request per token, so this
    | bounds how long a queued job runs; it is not an API limit.
    */
    'chunk_size' => (int) env('PUSH_CHUNK_SIZE', 100),

    /*
    | Tokens per topic subscribe/unsubscribe request. Firebase caps this at 1000.
    */
    'topic_chunk_size' => (int) env('PUSH_TOPIC_CHUNK_SIZE', 1000),

    /*
    | How long a token may go unrefreshed before its device is pruned. Keyed on
    | `token_refreshed_at`, not `last_used_at`, which a heartbeat keeps fresh.
    */
    'stale_token_days' => (int) env('PUSH_STALE_TOKEN_DAYS', 60),

    /*
    | How long a Firebase Installation ID that FCM calls invalid is kept without
    | its device re-registering (`token_refreshed_at`) before it is retired. A
    | made-up 22-character ID passes registration, so this is what ends it.
    */
    'invalid_installation_id_days' => (int) env('PUSH_INVALID_INSTALLATION_ID_DAYS', 7),

    /*
    | Devices kept per owner. Registering past it deletes the owner's least
    | recently used device instead of refusing, so a reinstall is never locked out.
    */
    'max_devices_per_owner' => (int) env('PUSH_MAX_DEVICES_PER_OWNER', 20),

    /*
    | Android notification channel per notification category. The ids are the
    | channels the mobile app creates; a category not listed lands on `general`.
    | A silent push (sound off) is only silent on a channel without sound, so the
    | app owns that choice.
    */
    'android_channels' => [
        'security' => 'account',
        'account' => 'account',
    ],

    /*
    | Channel for a push with sound off. Android 8+ lets the channel decide the
    | sound, so the app must create this id with no sound.
    */
    'android_silent_channel' => 'silent',

    /*
    | Client-side Firebase config, mirroring the VITE_* vars the browser SDK and
    | service worker read.
    */
    'web' => [
        'api_key' => env('VITE_FIREBASE_API_KEY'),
        'auth_domain' => env('VITE_FIREBASE_AUTH_DOMAIN'),
        'project_id' => env('VITE_FIREBASE_PROJECT_ID'),
        'storage_bucket' => env('VITE_FIREBASE_STORAGE_BUCKET'),
        'messaging_sender_id' => env('VITE_FIREBASE_MESSAGING_SENDER_ID'),
        'app_id' => env('VITE_FIREBASE_APP_ID'),
        'vapid_key' => env('VITE_FIREBASE_VAPID_KEY'),
    ],

];
