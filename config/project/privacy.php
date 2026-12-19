<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Project Personal Data Sources
    |--------------------------------------------------------------------------
    |
    | Appended to `config/privacy.php` `sources` at boot by
    | App\Support\ProjectConfig, so a project registers its own tables for export
    | and erasure without editing the foundation's file.
    |
    | A source implements App\Contracts\ErasesPersonalData, ExportsPersonalData,
    | or both. An Eloquent model with a `user_id` gets all of it from the
    | App\Traits\HasPersonalData trait:
    |
    |     final class Invoice extends Model implements ErasesPersonalData, ExportsPersonalData
    |     {
    |         use HasPersonalData;
    |     }
    |
    | This is a LIST, so entries append rather than replace.
    |
    */

    'sources' => [
        //
    ],

    /*
    |--------------------------------------------------------------------------
    | Project Minimum Retention
    |--------------------------------------------------------------------------
    |
    | Merged over `config/privacy.php` `minimum_retention` key by key: `days` (the
    | floor `privacy:check` holds the windows to, 0 to stop checking), `keys` (the
    | config keys checked) and `citation` (the law the warning names). No law is
    | named until you set one.
    |
    |     'minimum_retention' => [
    |         'days' => 730,
    |         'citation' => 'Retention schedule, section 4',
    |     ],
    |
    */

    'minimum_retention' => [
        //
    ],

    /*
    |--------------------------------------------------------------------------
    | Project Audit Scrub Keys
    |--------------------------------------------------------------------------
    |
    | Appended to `config/privacy.php` `scrub` at boot. An entry is an exact key,
    | or `*_suffix` for any key ending in `_suffix`. On an erased person's own
    | audit rows, the value under a `keys` entry is always redacted; `name_keys`
    | and `email_keys` redact it only when it equals a name or address the person
    | had. These are LISTS, so entries append.
    |
    |     'keys' => ['phone', 'national_id'],
    |
    */

    'scrub' => [
        'name_keys' => [],
        'email_keys' => [],
        'keys' => [],
    ],

    /*
    |--------------------------------------------------------------------------
    | Project Privacy Notice
    |--------------------------------------------------------------------------
    |
    | What Settings › Privacy says, for the project's jurisdiction. `null` keeps
    | the foundation value, which PRIVACY_REGULATOR and
    | PRIVACY_CONTACT_DESIGNATION set.
    |
    |     regulator    who a person may complain to; the sentence is left out
    |                  while it is empty
    |     designation  the contact's title ("Privacy contact" by default)
    |     extra_rights [title, detail] pairs appended to the rights the page
    |                  lists. A LIST, so entries append.
    |
    */

    'notice' => [
        'regulator' => null,
        'contact' => [
            'designation' => null,
        ],
        'extra_rights' => [
            //
        ],
    ],

];
