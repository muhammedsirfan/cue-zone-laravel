<?php

declare(strict_types=1);

namespace App\Support\Audit;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Request;
use OwenIt\Auditing\Contracts\Auditable;
use OwenIt\Auditing\Contracts\Resolver;

/**
 * Records *which* command produced an audit, not the whole command line.
 *
 * The package default writes the full `argv` into the audit's `url`. With
 * console auditing enabled that means arguments land in the trail verbatim —
 * `--password=…`, an API token, or a whole `tinker --execute` script — inside
 * the one table that is deliberately kept for a year. Only the command name is
 * needed to answer "what wrote this", so only the command name is stored.
 */
final class CommandSafeUrlResolver implements Resolver
{
    private const array SECRET_QUERY_KEYS = ['password', 'current_password', 'password_confirmation'];

    public static function resolve(Auditable $auditable): string
    {
        if (! empty($auditable->preloadedResolverData['url'] ?? null)) {
            return (string) $auditable->preloadedResolverData['url'];
        }

        return App::runningInConsole() ? self::commandName() : self::requestUrl();
    }

    /**
     * The request URL with password values in the query string masked, so the
     * deprecated `DELETE /customer/me?password=…` never reaches the audit trail.
     */
    public static function requestUrl(): string
    {
        return self::maskQuery(Request::fullUrl());
    }

    /**
     * Mask the secret values in a URL's query string. Keys match whatever their
     * case, and a URL with nothing secret in it is returned untouched.
     *
     * @param  list<string>  $extraKeys  query keys to mask besides the password ones
     */
    public static function maskQuery(string $url, array $extraKeys = []): string
    {
        [$base, $queryString] = array_pad(explode('?', $url, 2), 2, '');

        parse_str($queryString, $query);

        $secretKeys = array_map(strtolower(...), [...self::SECRET_QUERY_KEYS, ...$extraKeys]);
        $found = false;

        foreach ($query as $key => $value) {
            if (in_array(mb_strtolower((string) $key), $secretKeys, true)) {
                $query[$key] = '********';
                $found = true;
            }
        }

        return $found ? $base.'?'.Arr::query($query) : $url;
    }

    /**
     * `artisan <command>` — arguments and options are deliberately dropped.
     */
    public static function commandName(): string
    {
        $argv = Request::server('argv');

        if (! is_array($argv)) {
            return 'console';
        }

        $command = $argv[1] ?? null;

        // Options can carry values; only a bare command name is safe to keep.
        if (! is_string($command) || $command === '' || str_starts_with($command, '-')) {
            return 'console';
        }

        return 'artisan '.$command;
    }
}
