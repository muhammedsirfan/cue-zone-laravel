<?php

declare(strict_types=1);

namespace App\Support\Audit;

use App\Models\User;
use Exception;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Config;
use Lab404\Impersonate\Services\ImpersonateManager;
use OwenIt\Auditing\Contracts\UserResolver as UserResolverContract;
use Throwable;

/**
 * Resolves the *real* actor behind an audited change.
 *
 * The package default returns `Auth::user()`, which during an impersonation
 * session is the impersonated user — so everything an impersonator did was
 * recorded against the account they were standing in for, with no trace of who
 * actually did it. This returns the impersonator instead; the impersonated
 * account is preserved separately as an audit tag by
 * {@see ImpersonationAwareDatabaseDriver}, so both identities survive in the
 * trail.
 */
final class ImpersonationAwareUserResolver implements UserResolverContract
{
    /**
     * @return \Illuminate\Contracts\Auth\Authenticatable|null
     */
    public static function resolve()
    {
        $impersonator = self::impersonator();

        if ($impersonator instanceof User) {
            return $impersonator;
        }

        /** @var list<string> $guards */
        $guards = Config::get('audit.user.guards', [Config::get('auth.defaults.guard')]);

        foreach ($guards as $guard) {
            try {
                if (Auth::guard($guard)->check()) {
                    return Auth::guard($guard)->user();
                }
            } catch (Exception) {
                continue;
            }
        }

        return null;
    }

    /**
     * The user who started the active impersonation session, if any.
     */
    public static function impersonator(): ?User
    {
        $impersonatorId = self::impersonatorId();

        return $impersonatorId === null ? null : User::query()->find($impersonatorId);
    }

    /**
     * The account currently being impersonated — i.e. the authenticated user,
     * but only while an impersonation session is active.
     */
    public static function impersonatedUser(): ?User
    {
        if (self::impersonatorId() === null) {
            return null;
        }

        $user = Auth::guard(Config::get('auth.defaults.guard'))->user();

        return $user instanceof User ? $user : null;
    }

    /**
     * The impersonator's id, or null when not impersonating.
     *
     * Reads the session through the manager, which is unavailable in console
     * and queue contexts — those are never impersonating, so failure means null.
     */
    private static function impersonatorId(): int|string|null
    {
        try {
            $manager = app(ImpersonateManager::class);

            return $manager->isImpersonating() ? $manager->getImpersonatorId() : null;
        } catch (Throwable) {
            return null;
        }
    }
}
