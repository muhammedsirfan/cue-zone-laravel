<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Models\User;
use App\Support\Audit\CommandSafeUrlResolver;
use App\Support\Audit\SecurityAudit;
use App\Support\Http\UserAgent;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\Str;
use OwenIt\Auditing\Models\Audit;

/**
 * Audits authentication activity: sign-in, sign-out, failed attempts, lockouts
 * and completed password resets.
 *
 * None of these touch a model attribute, so the change-based audit trail never
 * saw them — leaving no way to answer "who signed in, from where, and who has
 * been trying to". The attempted password is never recorded.
 */
final class LogAuthenticationEvent
{
    public function handleLogin(Login $event): void
    {
        $this->record('auth.login', $event->user);
    }

    public function handleLogout(Logout $event): void
    {
        $this->record('auth.logout', $event->user);
    }

    public function handlePasswordReset(PasswordReset $event): void
    {
        $this->record('auth.password_reset', $event->user);
    }

    /**
     * A failed attempt. The user may not exist, so the audit records the address
     * that was tried rather than hanging off an account.
     */
    public function handleFailed(Failed $event): void
    {
        $this->recordAttempt('auth.failed', $event->user, (string) ($event->credentials['email'] ?? ''));
    }

    public function handleLockout(Lockout $event): void
    {
        $this->recordAttempt('auth.lockout', null, (string) ($event->request->input('email') ?? ''));
    }

    /**
     * A failed attempt against an address with no account describes someone who
     * is not our Data Principal, so the raw address is not ours to keep for the
     * 365 days a `security` tag buys. The HMAC is keyed because an email address
     * carries far too little entropy for a bare digest to resist a dictionary;
     * truncation still leaves ample room to correlate repeat attempts. The domain
     * survives because it is the part an analyst actually aggregates on.
     *
     * @return array<string, string>
     */
    private function minimisedIdentifier(string $email): array
    {
        if (! config('audit.hash_failed_logins', true)) {
            return ['email' => $email];
        }

        $normalized = mb_strtolower(mb_trim($email));

        return [
            'email_hash' => mb_substr(hash_hmac('sha256', $normalized, (string) config('app.key')), 0, 16),
            'email_domain' => str_contains($normalized, '@') ? Str::afterLast($normalized, '@') : '',
        ];
    }

    private function record(string $event, mixed $user): void
    {
        if (! $user instanceof User) {
            return;
        }

        SecurityAudit::record($event, $user, ['email' => $user->email], $user);
    }

    /**
     * Records an attempt that may not correspond to a real account. Written
     * directly rather than through {@see SecurityAudit} because there is no
     * subject model to hang it off when the address is unknown.
     */
    private function recordAttempt(string $event, mixed $user, string $email): void
    {
        if (! config('audit.enabled', true)) {
            return;
        }

        Audit::query()->create([
            'user_type' => $user instanceof User ? User::class : null,
            'user_id' => $user instanceof User ? $user->getKey() : null,
            'event' => $event,
            'auditable_type' => User::class,
            'auditable_id' => $user instanceof User ? $user->getKey() : 0,
            'old_values' => [],
            'new_values' => $user instanceof User
                ? ['email' => $user->email]
                : $this->minimisedIdentifier($email),
            'url' => CommandSafeUrlResolver::requestUrl(),
            'ip_address' => Request::ip(),
            'user_agent' => UserAgent::normalise(Request::userAgent(), UserAgent::AUDIT_MAX),
            'tags' => 'security',
        ]);
    }
}
