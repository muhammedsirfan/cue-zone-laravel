<?php

declare(strict_types=1);

namespace App\Support\Privacy;

use App\Models\User;
use Illuminate\Support\Str;
use OwenIt\Auditing\Models\Audit;

/**
 * De-personalises a user's audit trail instead of deleting it.
 *
 * The trail has genuine legitimate-interest value for security investigations —
 * who granted which privilege, who impersonated whom — and that value survives
 * the person leaving. What does not survive is their name, address, IP and user
 * agent, so those come out and the sequence of events stays.
 *
 * `user_id` is deliberately kept: it points at a row that is now anonymous, so
 * "the same actor did these five things" is still answerable without saying who
 * the actor was.
 */
final class AuditScrubber
{
    /**
     * @return array{scrubbed: int, deleted: int} Rewritten and removed rows,
     *                                            counted separately: an erasure
     *                                            receipt that merged them could
     *                                            not tell an operator whether
     *                                            history was rewritten or lost.
     */
    public function scrub(User $user, string $previousName, string $previousEmail): array
    {
        $morph = $user->getMorphClass();

        // Every name and address this person has EVER had, recovered from the
        // rename history the trail itself recorded. Scrubbing only the current
        // pair left the old one plainly readable on the audit page after the
        // system reported a successful erasure.
        [$names, $emails] = $this->historicalIdentities($user, $morph, $previousName, $previousEmail);

        // Before the redaction below, which would rewrite the very addresses
        // these rows are matched on and leave them undeletable.
        $deleted = 0;

        foreach ($emails as $email) {
            // A harvested address is not proof the subject owned it: an admin can
            // typo someone else's address onto this account and correct it, and
            // both halves are audited. If a live account holds it now, the failed
            // attempts against it are THAT person's security evidence — deleting
            // them destroys a different Data Principal's record of an attack.
            if ($this->belongsToAnotherUser($email, $user)) {
                continue;
            }

            $deleted += $this->deleteFailedAttempts($email);
        }

        $scrubbed = 0;

        // chunkById, not cursor: rows are written inside the loop, and streaming a
        // result set while updating it depends on buffered queries being on.
        $this->inScope($user, $morph)->chunkById(500, function ($audits) use ($morph, $user, $names, $emails, &$scrubbed): void {
            foreach ($audits as $audit) {
                $aboutSubject = $audit->auditable_type === $morph
                    && (int) $audit->auditable_id === (int) $user->getKey();

                $attributes = [
                    'ip_address' => null,
                    'user_agent' => null,
                    // The query string carries `filter[search]=<email>` from the
                    // datatable, so the path is the only part safe to keep.
                    'url' => $this->path($audit->url),
                ];

                // Values are only redacted on rows ABOUT this person. On a row they
                // merely caused, the values describe someone else's record — and a
                // shared name would otherwise rewrite that colleague's history.
                if ($aboutSubject) {
                    $attributes['old_values'] = $this->redact($audit->old_values, $names, $emails);
                    $attributes['new_values'] = $this->redact($audit->new_values, $names, $emails);
                }

                $audit->forceFill($attributes)->save();

                $scrubbed++;
            }
        });

        return ['scrubbed' => $scrubbed, 'deleted' => $deleted];
    }

    /**
     * Exact or `*_`-suffixed, not a bare substring.
     *
     * `str_contains($key, 'name')` also matched `filename` and `hostname`, so a
     * file happening to be named after its owner would have been rewritten.
     */
    private function isNameKey(string $key): bool
    {
        return $this->keyMatches($key, 'privacy.scrub.name_keys');
    }

    /** Excludes `email_hash` and `email_domain`, which are derived, not the address. */
    private function isEmailKey(string $key): bool
    {
        return $this->keyMatches($key, 'privacy.scrub.email_keys');
    }

    /** Always redacted on the subject's own rows, whatever the value is. */
    private function isScrubbedKey(string $key): bool
    {
        return $this->keyMatches($key, 'privacy.scrub.keys');
    }

    /** A pattern is an exact key, or `*_suffix` to match a key ending in `_suffix`; anything else matches nothing. */
    private function keyMatches(string $key, string $configKey): bool
    {
        $key = mb_strtolower($key);

        foreach ((array) config($configKey, []) as $pattern) {
            $pattern = mb_strtolower((string) $pattern);

            if (($pattern !== '' && $pattern === $key) || (preg_match('/^\*_[a-z0-9_]+$/', $pattern) === 1 && str_ends_with($key, mb_substr($pattern, 1)))) {
                return true;
            }
        }

        return false;
    }

    /** `%` and `_` are LIKE wildcards, and both are legal in an email address. */
    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }

    private function belongsToAnotherUser(string $email, User $subject): bool
    {
        return User::withTrashed()
            ->whereKeyNot($subject->getKey())
            ->whereNull('erased_at')
            ->where('email', $email)
            ->exists();
    }

    /**
     * @return array{0: list<string>, 1: list<string>}
     */
    private function historicalIdentities(User $user, string $morph, string $name, string $email): array
    {
        $names = [$name];
        $emails = [$email];

        $nameKeys = array_values(array_unique([
            'first_name',
            'last_name',
            ...array_filter((array) config('privacy.scrub.name_keys', []), static fn (mixed $key): bool => is_string($key) && $key !== '' && ! str_contains($key, '*')),
        ]));

        $rows = Audit::query()
            ->where('auditable_type', $morph)
            ->where('auditable_id', $user->getKey())
            ->cursor();

        foreach ($rows as $audit) {
            foreach ([$audit->old_values, $audit->new_values] as $values) {
                if (! is_array($values)) {
                    continue;
                }

                foreach ($nameKeys as $key) {
                    if (isset($values[$key]) && is_string($values[$key])) {
                        $names[] = $values[$key];
                    }
                }

                // The `email` key only. Harvesting every `*_email` would sweep in
                // colleagues who appear on this person's rows, and those addresses
                // drive deletions.
                if (isset($values['email']) && is_string($values['email'])) {
                    $emails[] = $values['email'];
                }
            }
        }

        $placeholder = (string) config('privacy.erased.name', 'Deleted user');

        return [
            array_values(array_unique(array_filter($names, static fn (string $v): bool => $v !== '' && $v !== $placeholder))),
            array_values(array_unique(array_filter($emails, static fn (string $v): bool => $v !== ''))),
        ];
    }

    /** @return \Illuminate\Database\Eloquent\Builder<Audit> */
    private function inScope(User $user, string $morph)
    {
        return Audit::query()->where(function (\Illuminate\Contracts\Database\Query\Builder $query) use ($user, $morph): void {
            $query->where(function (\Illuminate\Contracts\Database\Query\Builder $causer) use ($user, $morph): void {
                $causer->where('user_type', $morph)->where('user_id', $user->getKey());
            })->orWhere(function (\Illuminate\Contracts\Database\Query\Builder $subject) use ($user, $morph): void {
                $subject->where('auditable_type', $morph)->where('auditable_id', $user->getKey());
            });
        });
    }

    /**
     * Failed attempts against the erased address.
     *
     * Matched on the keyed fingerprint the listener writes, and on the raw
     * address too because `AUDIT_HASH_FAILED_LOGINS=false` stores that instead.
     * Deleted rather than scrubbed: once the account is gone there is nothing
     * left to investigate, and the row is nothing but the identifier.
     */
    private function deleteFailedAttempts(string $previousEmail): int
    {
        $normalized = mb_strtolower(mb_trim($previousEmail));
        $fingerprint = mb_substr(hash_hmac('sha256', $normalized, (string) config('app.key')), 0, 16);

        // The LIKE only narrows the candidates; every row is then compared on the
        // decoded value before it is deleted. A bare substring match is not safe
        // here on two counts: one address contains another ("dan@example.com" is
        // inside "jordan@example.com"), and `_` is a LIKE wildcard, so
        // "dan_smith@…" would also match "danXsmith@…". Either would delete a
        // different person's security trail.
        $candidates = Audit::query()
            ->whereIn('event', ['auth.failed', 'auth.lockout'])
            ->where(function (\Illuminate\Contracts\Database\Query\Builder $query) use ($fingerprint, $normalized): void {
                $query->where('new_values', 'like', '%'.$this->escapeLike($fingerprint).'%')
                    ->orWhere('new_values', 'like', '%'.$this->escapeLike($normalized).'%');
            })
            ->cursor();

        $ids = [];

        foreach ($candidates as $audit) {
            $values = $audit->new_values;

            if (! is_array($values)) {
                continue;
            }

            $matchesAddress = isset($values['email'])
                && is_string($values['email'])
                && mb_strtolower($values['email']) === $normalized;

            $matchesFingerprint = isset($values['email_hash']) && $values['email_hash'] === $fingerprint;

            if ($matchesAddress || $matchesFingerprint) {
                $ids[] = $audit->getKey();
            }
        }

        return $ids === [] ? 0 : Audit::query()->whereIn('id', $ids)->delete();
    }

    private function path(?string $url): ?string
    {
        if ($url === null || $url === '') {
            return $url;
        }

        return Str::before($url, '?');
    }

    /**
     * Replaces identity values under identity KEYS only.
     *
     * Matching any string anywhere rewrote unrelated data: a user named "Pending"
     * would have turned a product's `status: Pending` into "Deleted user".
     *
     * @param  array<array-key, mixed>|null  $values
     * @param  list<string>  $names
     * @param  list<string>  $emails
     * @return array<array-key, mixed>|null
     */
    private function redact(?array $values, array $names, array $emails): ?array
    {
        if ($values === null) {
            return null;
        }

        $placeholder = (string) config('privacy.erased.name', 'Deleted user');
        $lowerNames = array_map(mb_strtolower(...), $names);
        $lowerEmails = array_map(mb_strtolower(...), $emails);

        $result = [];

        foreach ($values as $key => $value) {
            if ($value !== null && $this->isScrubbedKey((string) $key)) {
                $result[$key] = '[erased]';

                continue;
            }

            if (is_array($value)) {
                $result[$key] = $this->redact($value, $names, $emails);

                continue;
            }

            if (! is_string($value)) {
                $result[$key] = $value;

                continue;
            }

            $lower = mb_strtolower($value);

            $result[$key] = match (true) {
                $this->isEmailKey((string) $key) && in_array($lower, $lowerEmails, true) => '[erased]',
                $this->isNameKey((string) $key) && in_array($lower, $lowerNames, true) => $placeholder,
                default => $value,
            };
        }

        return $result;
    }
}
