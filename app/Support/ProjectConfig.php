<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Contracts\Config\Repository;

/**
 * Folds the project's own config into the foundation's.
 *
 * Laravel loads `config/project/uploads.php` as `project.uploads`, so a project
 * declares its upload types and campaign channels there instead of editing the
 * foundation's `config/uploads.php`, which keeps the starter's files as
 * shipped.
 *
 * Entries replace wholesale rather than merging key by key: a half-overridden
 * upload type would validate against a mix of both rule sets, which is never
 * what redefining one means.
 */
final class ProjectConfig
{
    /** Foundation key => the `project.*` key whose entries fold into it. */
    private const array MERGES = [
        'uploads.types' => 'project.uploads.types',
        'campaigns.channels' => 'project.campaigns.channels',
        'campaigns.customer_defaults' => 'project.campaigns.customer_defaults',
        'privacy.sources' => 'project.privacy.sources',
        'privacy.minimum_retention' => 'project.privacy.minimum_retention',
        'privacy.scrub.name_keys' => 'project.privacy.scrub.name_keys',
        'privacy.scrub.email_keys' => 'project.privacy.scrub.email_keys',
        'privacy.scrub.keys' => 'project.privacy.scrub.keys',
        'privacy.notice.extra_rights' => 'project.privacy.notice.extra_rights',
        'mobile.rate_limits' => 'project.mobile.rate_limits',
        'mobile.erasers' => 'project.mobile.erasers',
        'sms.drivers' => 'project.integrations.sms.drivers',
        'captcha.drivers' => 'project.integrations.captcha.drivers',
        'exports.definitions' => 'project.exports.definitions',
        'search.sources' => 'project.search.sources',
        'security.csp.extra' => 'project.security.csp.extra',
        'security.tokens.idle_models' => 'project.security.tokens.idle_models',
        'security.otp.limits' => 'project.security.otp.limits',
        'telescope.hidden.parameters' => 'project.telescope.hidden.parameters',
        'telescope.hidden.headers' => 'project.telescope.hidden.headers',
        'telescope.hidden.response' => 'project.telescope.hidden.response',
    ];

    /**
     * Foundation key => the `project.*` key whose value replaces it. A single
     * value, not a collection, so there is nothing to merge; `null` in the project
     * file means "not decided" and leaves the foundation's (often env-driven)
     * value alone, while `false` and `0` are decisions.
     */
    private const array SCALARS = [
        'appearance.default' => 'project.appearance.default',
        'appearance.chrome.light' => 'project.appearance.chrome.light',
        'appearance.chrome.dark' => 'project.appearance.chrome.dark',
        'security.staff_password_reset' => 'project.security.staff_password_reset',
        'privacy.notice.regulator' => 'project.privacy.notice.regulator',
        'privacy.notice.contact.designation' => 'project.privacy.notice.contact.designation',
    ];

    /**
     * Both merge kinds fall out of the spread below: a keyed array (upload types)
     * has the project's entries REPLACE the foundation's by key, while a numeric
     * list (privacy sources) APPENDS. That difference is deliberate — a project
     * redefines an upload type, but only ever adds a data source.
     */
    public static function merge(Repository $config): void
    {
        foreach (self::MERGES as $target => $source) {
            $additions = $config->get($source, []);

            if (! is_array($additions) || $additions === []) {
                continue;
            }

            $config->set($target, [
                ...(array) $config->get($target, []),
                ...$additions,
            ]);
        }

        foreach (self::SCALARS as $target => $source) {
            $value = $config->get($source);

            if ($value !== null) {
                $config->set($target, $value);
            }
        }
    }
}
