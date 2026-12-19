<?php

declare(strict_types=1);

namespace App\Support\Privacy;

use App\Enums\ErasureTier;
use App\Enums\StatusEnum;
use App\Models\User;
use App\Support\Audit\SecurityAudit;
use App\Support\Privacy\Sources\PasswordResetTokenSource;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Telescope\Telescope;
use RuntimeException;

/**
 * Removes a user's personal data, in two tiers.
 *
 * {@see ErasureTier::Operational} is telemetry that stops being needed the moment
 * someone leaves; {@see ErasureTier::Identity} is the name and address, which may
 * be under a statutory retention obligation for years. The identity tier is never
 * run on a timer — someone has to decide the obligation has expired.
 */
final readonly class UserEraser
{
    public function __construct(private AuditScrubber $audits) {}

    public function erase(User $user, ?User $actor = null, bool $dryRun = false): ErasureReport
    {
        return $this->run($user, null, $actor, $dryRun);
    }

    /** Tier one only: the user row keeps its name and address. */
    public function purgeOperationalData(User $user, bool $dryRun = false): ErasureReport
    {
        return $this->run($user, ErasureTier::Operational, null, $dryRun);
    }

    private function run(User $user, ?ErasureTier $tier, ?User $actor, bool $dryRun): ErasureReport
    {
        // Telescope records the queries an erasure runs — including the DELETEs and
        // the anonymising UPDATE, both of which quote the very address being
        // removed. Left recording, the erasure writes back more of the person than
        // it managed to delete, and no amount of cleanup afterwards can win the
        // race against its own tail.
        if (class_exists(Telescope::class)) {
            return Telescope::withoutRecording(fn (): ErasureReport => $this->erasePersonalDataFor($user, $tier, $actor, $dryRun));
        }

        return $this->erasePersonalDataFor($user, $tier, $actor, $dryRun);
    }

    private function erasePersonalDataFor(User $user, ?ErasureTier $tier, ?User $actor, bool $dryRun): ErasureReport
    {
        PersonalDataRegistry::validate();

        $erasesIdentity = $tier !== ErasureTier::Operational;

        // Guarded here, not only in the command: the service is the documented
        // entry point, so a project calling it directly could otherwise erase the
        // one account that bypasses every gate.
        if ($erasesIdentity && $user->isSuperAdmin()) {
            throw new RuntimeException('The super-admin cannot be erased.');
        }

        if ($erasesIdentity && $user->erased_at !== null) {
            return ErasureReport::alreadyErased();
        }

        // Before the dry run and before any purge: the preview must show a refusal,
        // and external state cannot be put back. Identity erasure only; the
        // operational prune removes telemetry, not the person.
        if ($erasesIdentity) {
            $refusals = PersonalDataRegistry::refusals($user);

            if ($refusals !== []) {
                return ErasureReport::refused($refusals, $dryRun);
            }
        }

        if ($dryRun) {
            return $this->preview($user, $tier);
        }

        $previousName = (string) $user->name;
        $previousEmail = (string) $user->email;

        // Outside the transaction: a filesystem delete cannot be rolled back, so
        // a later failure leaves rows pointing at missing files — which every
        // read path already guards. The opposite order strands the blobs, and the
        // blobs are the personal data.
        $filesPurged = 0;

        foreach (PersonalDataRegistry::externalPurgers($tier) as $source) {
            $filesPurged += $source::purgeExternalState($user);
        }

        $counts = [];

        DB::transaction(function () use ($user, $tier, $erasesIdentity, $previousName, $previousEmail, &$counts): void {
            // First, while the address is still on the row to match against: the
            // reset-token table is keyed BY the email.
            if ($erasesIdentity) {
                $counts[PasswordResetTokenSource::personalDataLabel()] = PasswordResetTokenSource::erasePersonalData($user);
            }

            foreach (PersonalDataRegistry::erasers($tier) as $source) {
                if ($source === PasswordResetTokenSource::class) {
                    continue;
                }

                $counts[$source::personalDataLabel()] = $source::erasePersonalData($user);
            }

            if (! $erasesIdentity) {
                return;
            }

            // Spatie fires events for these, so LogPrivilegeChange records the
            // revocation — accountability for the erasure, at no extra cost.
            $user->syncRoles([]);
            $user->syncPermissions([]);

            $user->forceFill([
                'name' => (string) config('privacy.erased.name', 'Deleted user'),
                // Unique by construction, and it frees the real address for a
                // re-hire. `.invalid` is reserved by RFC 6761, so nothing can
                // ever attempt delivery to it.
                'email' => 'erased-'.$user->uuid.'@'.config('privacy.erased.email_domain', 'erased.invalid'),
                'password' => Hash::make(Str::random(64)),
                'remember_token' => null,
                'email_verified_at' => null,
                'locale' => null,
                'status' => StatusEnum::Disabled->value,
                'erased_at' => now(),
                // saveQuietly, not save: a normal save fires Auditable and writes
                // a fresh audit row containing the very name and address the
                // scrub below is about to remove.
            ])->saveQuietly();

            // saveQuietly() fires no `updated` event, so the token hook in
            // User::booted() does not run for an erasure. Do it here.
            $user->revokeApiTokens();

            $audits = $this->audits->scrub($user, $previousName, $previousEmail);

            $counts['audits_scrubbed'] = $audits['scrubbed'];
            $counts['audits_deleted'] = $audits['deleted'];

            $user->delete();
        });

        $report = new ErasureReport($counts, $filesPurged);

        if ($erasesIdentity) {
            // After the scrub, and counts only — a receipt naming the erased
            // person would undo the erasure.
            SecurityAudit::record('privacy.erased', $user, $report->toArray(), $actor);
        }

        return $report;
    }

    /**
     * Counts from the ERASERS, not the exporters. Not every source can export —
     * the reset-token table is keyed by email and has nothing to show a subject —
     * so counting exports would quietly omit rows the real run will delete, in
     * the one output an operator relies on before an irreversible action.
     */
    private function preview(User $user, ?ErasureTier $tier): ErasureReport
    {
        $counts = [];

        foreach (PersonalDataRegistry::erasers($tier) as $source) {
            $counts[$source::personalDataLabel()] = $source::countPersonalData($user);
        }

        return new ErasureReport($counts, dryRun: true);
    }
}
