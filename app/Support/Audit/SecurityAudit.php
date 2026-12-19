<?php

declare(strict_types=1);

namespace App\Support\Audit;

use App\Models\User;
use App\Support\Http\UserAgent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Request;
use OwenIt\Auditing\Models\Audit;

/**
 * Writes audit rows for things Eloquent model events never see.
 *
 * `owen-it/laravel-auditing` records model attribute changes. Three of the most
 * security-relevant events in this app are not attribute changes at all:
 *
 * - role/permission grants, which are pivot writes (`model_has_roles`,
 *   `role_has_permissions`) and fire no model events;
 * - impersonation start/stop, which is session state;
 * - authentication (login, logout, failed attempts, lockouts).
 *
 * Each is captured here as a first-class audit row so the trail answers "who
 * changed who could do what, and who signed in", not just "which columns moved".
 */
final class SecurityAudit
{
    /**
     * Record a security event against the subject it concerns.
     *
     * @param  array<string, mixed>  $values
     */
    public static function record(string $event, Model $subject, array $values = [], ?User $causer = null): ?Audit
    {
        if (! Config::get('audit.enabled', true)) {
            return null;
        }

        $causer ??= ImpersonationAwareUserResolver::resolve();
        $impersonated = ImpersonationAwareUserResolver::impersonatedUser();

        $tags = ['security'];

        if ($impersonated instanceof User) {
            $tags[] = 'impersonating:'.$impersonated->getKey();
        }

        return Audit::query()->create([
            'user_type' => $causer === null ? null : $causer::class,
            'user_id' => $causer?->getKey(),
            'event' => $event,
            'auditable_type' => $subject::class,
            'auditable_id' => $subject->getKey(),
            'old_values' => [],
            'new_values' => $values,
            'url' => self::url(),
            'ip_address' => Request::ip(),
            'user_agent' => UserAgent::normalise(Request::userAgent(), UserAgent::AUDIT_MAX),
            'tags' => implode(',', $tags),
        ]);
    }

    /**
     * The originating command name or request URL. Console arguments are
     * deliberately dropped — see {@see CommandSafeUrlResolver}.
     */
    private static function url(): string
    {
        return app()->runningInConsole()
            ? CommandSafeUrlResolver::commandName()
            : CommandSafeUrlResolver::requestUrl();
    }
}
