<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use App\Support\Privacy\UserEraser;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Laravel\Telescope\Telescope;

/**
 * Erases a user's personal data, including the identity tier.
 *
 * Deliberately a command rather than a button. For workforce data, erasure is
 * heavily qualified — employment, tax and payroll retention duties override it
 * — so someone has to decide the obligation has expired before this runs.
 * `--dry-run` is what they should run first.
 */
#[Description("Erase a user's personal data")]
#[Signature('app:erase-user
    {user : id, uuid or email address}
    {--actor= : id or uuid of whoever authorised this}
    {--dry-run : Report what would be erased and stop}
    {--force : Skip the confirmation prompt}')]
final class EraseUser extends Command
{
    public function handle(UserEraser $eraser): int
    {
        // Telescope records a command's arguments when it terminates — which for
        // these is the address of the person being erased or exported, written
        // back after the purge has already run. Nothing about these commands
        // belongs in a debugging feed.
        if (class_exists(Telescope::class)) {
            Telescope::stopRecording();
        }

        $user = $this->resolve((string) $this->argument('user'));

        if (! $user instanceof User) {
            $this->components->error('No such user.');

            return self::FAILURE;
        }

        if ($user->isSuperAdmin()) {
            $this->components->error('The super-admin cannot be erased.');

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');

        if (! $dryRun && ! $this->confirmed($user)) {
            $this->components->warn('Aborted.');

            return self::FAILURE;
        }

        $report = $eraser->erase($user, $this->resolveActor(), $dryRun);

        if ($report->isRefused()) {
            foreach ($report->refusals as $refusal) {
                $this->components->error("Refused [{$refusal->code}]: {$refusal->message}");
            }

            return self::FAILURE;
        }

        if ($report->alreadyErased) {
            $this->components->info('Already erased; nothing to do.');

            return self::SUCCESS;
        }

        foreach ($report->counts as $label => $count) {
            $this->components->twoColumnDetail($label, (string) $count);
        }

        if ($dryRun) {
            // Not "0": a preview cannot count external state without performing
            // it, and printing a zero beside "files purged" told the operator
            // nothing would be deleted from disk when the real run deletes plenty.
            $this->components->twoColumnDetail('files and subscriptions', 'not counted in a dry run');
            $this->components->info('Dry run: nothing was changed.');

            return self::SUCCESS;
        }

        $this->components->twoColumnDetail('external state removed', (string) $report->filesPurged);
        $this->components->info('Erased.');

        return self::SUCCESS;
    }

    private function confirmed(User $user): bool
    {
        if ($this->option('force')) {
            return true;
        }

        // Irreversible, so refuse to guess in a script. --force is the explicit
        // opt-in a scheduler or CI run has to make.
        if (! $this->input->isInteractive()) {
            $this->components->error('Refusing to erase non-interactively without --force.');

            return false;
        }

        return $this->confirm("Permanently erase {$user->email}? This cannot be undone.", false);
    }

    private function resolveActor(): ?User
    {
        $actor = $this->option('actor');

        return $actor === null ? null : $this->resolve((string) $actor);
    }

    private function resolve(string $identifier): ?User
    {
        return User::query()
            ->withTrashed()
            ->where('uuid', $identifier)
            ->orWhere('email', $identifier)
            ->orWhere('id', is_numeric($identifier) ? (int) $identifier : 0)
            ->first();
    }
}
