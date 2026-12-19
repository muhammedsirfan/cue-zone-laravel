<?php

declare(strict_types=1);

namespace App\Support\Api;

use App\Models\Customer;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * A token id the client can hold without learning anything about the table.
 *
 * The row id is sequential, so exposing it would leak how many tokens exist and
 * invite guessing. The HMAC is keyed with `app.key` and cannot be reversed or
 * forged; resolving compares against the caller's own tokens only, so an id
 * that belongs to someone else matches nothing.
 */
final class OpaqueTokenId
{
    public static function for(PersonalAccessToken $token): string
    {
        return mb_substr(hash_hmac('sha256', 'token:'.$token->getKey(), (string) config('app.key')), 0, 32);
    }

    public static function resolve(Customer $customer, string $opaque): ?PersonalAccessToken
    {
        foreach ($customer->tokens()->cursor() as $token) {
            if (hash_equals(self::for($token), $opaque)) {
                return $token;
            }
        }

        return null;
    }
}
