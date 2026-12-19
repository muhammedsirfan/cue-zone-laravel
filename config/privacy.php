<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Master Switch
    |--------------------------------------------------------------------------
    |
    | Off by default. Retention is a legal judgement the project owner has to
    | make, so a fresh clone must not start deleting anyone's data on a timer
    | because a template decided to.
    |
    | What this gates, and nothing else:
    |   - the three retention schedules in routes/foundation/console.php
    |     (notifications:prune, privacy:prune-exports, app:purge-stale-users)
    |   - whether `privacy:check` fails the build or only reports
    |   - the registry-completeness test, which otherwise fails a project the
    |     moment it adds a table with a user_id
    |
    | Erasure and access requests stay available either way: `app:erase-user`
    | and `app:export-user` answer a request by hand on day one. A dormant
    | module still has to be able to honour one.
    |
    | Turning it on: docs/foundation/privacy.md.
    |
    */

    'enabled' => env('PRIVACY_ENABLED', false),

    /*
    |--------------------------------------------------------------------------
    | Personal Data Sources
    |--------------------------------------------------------------------------
    |
    | Everything that holds personal data about a user, in the order it should be
    | processed. Each entry implements ErasesPersonalData, ExportsPersonalData or
    | both. A project appends its own models in config/project/privacy.php rather
    | than editing this list.
    |
    */

    'sources' => [
        App\Models\UserDevice::class,
        App\Models\UserNotificationPreference::class,
        App\Models\TemporaryFile::class,
        App\Models\StoredUpload::class,
        App\Models\Draft::class,
        App\Models\SavedTableView::class,
        App\Models\DataExport::class,
        App\Support\Privacy\Sources\SessionSource::class,
        App\Support\Privacy\Sources\NotificationSource::class,
        App\Support\Privacy\Sources\PersonalAccessTokenSource::class,
        App\Support\Privacy\Sources\PasswordResetTokenSource::class,
        App\Support\Privacy\Sources\OneTimeCodeSource::class,
        App\Support\Privacy\Sources\CampaignFilterSource::class,
        App\Support\Privacy\Sources\CampaignDeliverySource::class,
        App\Support\Privacy\Sources\TelescopeSource::class,
        App\Support\Privacy\Sources\AuditSource::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Audit Scrub Keys
    |--------------------------------------------------------------------------
    |
    | Which keys of an audit row's old and new values the eraser rewrites, on rows
    | about the erased person only. An entry is an exact key, or `*_suffix` for any
    | key ending in `_suffix`.
    |
    |   name_keys   the value is replaced by the erased name when it equals a name
    |               the person ever had
    |   email_keys  the value is replaced by `[erased]` when it equals an address
    |               the person ever had
    |   keys        the value is replaced by `[erased]` whatever it is, for
    |               identifiers such as `phone` or `national_id`
    |
    | A project appends its own in config/project/privacy.php `scrub`. These are
    | LISTS, so entries append rather than replace.
    |
    */

    'scrub' => [
        'name_keys' => ['name', 'username', '*_name'],
        'email_keys' => ['email', '*_email'],
        'keys' => [],
    ],

    /*
    |--------------------------------------------------------------------------
    | Personal Upload Types
    |--------------------------------------------------------------------------
    |
    | Types whose files are ABOUT the person, and so are deleted when they are
    | erased. Everything else is a business asset they merely happened to upload —
    | a product image, an editor image inside someone's page, an email attachment —
    | and is detached instead: the row's `user_id` is nulled and the file stays.
    |
    | An allowlist, deliberately. The failure mode of forgetting to list a type is
    | keeping a file that could have gone, which is recoverable; the failure mode
    | of a denylist is destroying a business record, which is not.
    |
    */

    'personal_upload_types' => ['avatar'],

    'delete_uploaded_files' => (bool) env('PRIVACY_DELETE_UPLOADED_FILES', true),

    /*
    |--------------------------------------------------------------------------
    | Retention
    |--------------------------------------------------------------------------
    |
    | `operational_days` is how long a disabled or soft-deleted user's operational
    | data survives — sessions, devices, notifications. None of it has employment
    | record value, and it is the monitoring data, so it goes first and on a short
    | clock. Identity erasure is deliberately NOT on a timer: it is a judgement
    | call about whether a retention obligation has expired.
    |
    | Set any window to 0 to disable that prune.
    |
    */

    'retention' => [
        'operational_days' => (int) env('PRIVACY_OPERATIONAL_RETENTION_DAYS', 365),
        'notification_days' => (int) env('NOTIFICATION_RETENTION_DAYS', 180),

        // Access responses written by `app:export-user`. Each file is a
        // complete copy of one person's data, so it must not outlive the request
        // it answered by much — deliver it, then let this remove it. Regenerating
        // one costs a single command.
        'export_days' => (int) env('PRIVACY_EXPORT_RETENTION_DAYS', 7),
    ],

    /*
    |--------------------------------------------------------------------------
    | Minimum Retention
    |--------------------------------------------------------------------------
    |
    | The floor `privacy:check` holds the listed retention windows to. A window
    | below it only warns. Which law sets the floor is the project's call, so none
    | is named here: set `citation` to the rule the warning should quote, or `days`
    | to 0 to stop checking.
    |
    | A project replaces any of the three keys in config/project/privacy.php
    | `minimum_retention`, or with PRIVACY_MINIMUM_RETENTION_DAYS and
    | PRIVACY_MINIMUM_RETENTION_CITATION.
    |
    */

    'minimum_retention' => [
        'days' => (int) env('PRIVACY_MINIMUM_RETENTION_DAYS', 365),
        'keys' => ['audit.retention.days', 'audit.retention.security_days', 'privacy.retention.operational_days'],
        'citation' => env('PRIVACY_MINIMUM_RETENTION_CITATION'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Access Request Responses
    |--------------------------------------------------------------------------
    |
    | Where `app:export-user` writes and `privacy:prune-exports` reaps. Outside
    | `app/private`, whose files are swept into every backup: a response must not
    | acquire a retention period longer than the request it answered.
    |
    | config/backup.php excludes the same path from archives by reading the same
    | variable, so the two cannot drift.
    |
    */

    'export_path' => env('PRIVACY_EXPORT_PATH', storage_path('app/exports')),

    /*
    |--------------------------------------------------------------------------
    | Privacy Notice
    |--------------------------------------------------------------------------
    |
    | Settings › Privacy publishes who answers requests and complaints about
    | personal data. The page is hidden until a contact email is set, and is
    | independent of `enabled` above.
    |
    | No country is named by default. `regulator` is who a person may complain to
    | if they are not satisfied (the sentence is left out while it is empty), and
    | `designation` is the contact's title, for example "Data Protection Officer"
    | or "Grievance Officer". `extra_rights` appends [title, detail] pairs to the
    | rights the page lists, for a right a jurisdiction adds.
    |
    | A project sets them in config/project/privacy.php `notice`, or with the
    | PRIVACY_* variables.
    |
    */

    'notice' => [
        'organisation' => env('PRIVACY_ORGANISATION', env('APP_NAME', 'Laravel')),
        'contact' => [
            'name' => env('PRIVACY_CONTACT_NAME'),
            'designation' => env('PRIVACY_CONTACT_DESIGNATION', 'Privacy contact'),
            'email' => env('PRIVACY_CONTACT_EMAIL'),
            'phone' => env('PRIVACY_CONTACT_PHONE'),
            'address' => env('PRIVACY_CONTACT_ADDRESS'),
        ],
        'regulator' => env('PRIVACY_REGULATOR'),
        'extra_rights' => [],
        'grievance_days' => (int) env('PRIVACY_GRIEVANCE_DAYS', 30),
        'url' => env('PRIVACY_NOTICE_URL'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Erasure Placeholders
    |--------------------------------------------------------------------------
    |
    | What an erased user's row is overwritten with. The address is built from the
    | row's own uuid so it satisfies the unique index by construction, and frees
    | the real address for a re-hire. `.invalid` is reserved by RFC 6761, so
    | nothing can ever attempt delivery to it.
    |
    */

    'erased' => [
        'name' => env('PRIVACY_ERASED_NAME', 'Deleted user'),
        'email_domain' => env('PRIVACY_ERASED_EMAIL_DOMAIN', 'erased.invalid'),
    ],

];
