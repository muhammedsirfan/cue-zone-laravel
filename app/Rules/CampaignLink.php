<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Where a customer campaign may send the tap: a path inside the app, a deep
 * link in one of the app's own schemes (`campaigns.app_link_schemes`), or an
 * https link to a host listed in `campaigns.app_link_hosts`. Anything else (another site, `javascript:`,
 * a protocol-relative `//host`) is refused, because the message arrives from
 * a sender the customer trusts.
 */
final class CampaignLink implements ValidationRule
{
    public static function allows(string $link): bool
    {
        if (preg_match('/[\x00-\x20\\\\]/', $link) === 1) {
            return false;
        }

        if (str_starts_with($link, '/')) {
            return ! str_starts_with($link, '//');
        }

        $parts = parse_url($link);

        if ($parts === false || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        $scheme = mb_strtolower((string) ($parts['scheme'] ?? ''));

        if ($scheme === 'https') {
            return ($parts['port'] ?? 443) === 443
                && in_array(mb_strtolower((string) ($parts['host'] ?? '')), array_map(mb_strtolower(...), (array) config('campaigns.app_link_hosts')), true);
        }

        // Only the app's own schemes: a blocklist lets intent://, googlechrome://, ftp:// and the like through.
        return $scheme !== ''
            && in_array($scheme, array_map(mb_strtolower(...), (array) config('campaigns.app_link_schemes')), true)
            && str_starts_with(mb_substr($link, mb_strlen($scheme) + 1), '//');
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! self::allows($value)) {
            $fail('The :attribute must be a path in the app, an app deep link, or a link to an allowed host.');
        }
    }
}
