<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Privacy\PersonalDataRegistry;
use App\Support\ProductionConfigCheck;
use App\Support\Uploads\StoredFile;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

/**
 * Audits runtime configuration for data-protection hazards.
 *
 * A check rather than a boot-time exception on purpose: refusing to boot on a
 * misconfigured environment turns a privacy problem into an outage, which is not
 * an improvement. Run it in CI and at the end of a deploy, where a non-zero exit
 * is a useful signal and nobody is locked out.
 *
 * Reports without failing while `privacy.enabled` is off, so the findings are
 * visible from day one but only start blocking a build once someone has decided
 * the project is subject to them.
 */
#[Description('Check runtime configuration for data-protection hazards')]
#[Signature('privacy:check')]
final class PrivacyCheck extends Command
{
    public function handle(): int
    {
        $production = ! ProductionConfigCheck::isDevelopmentEnvironment();
        $failures = [];
        $warnings = [];

        // A log mailer writes the full message — recipient address, subject and
        // body — into storage/logs, which is retained for days and swept into
        // every backup archive. ProductionConfigCheck owns what counts as one.
        if ($production) {
            $visited = [];

            array_push($failures, ...ProductionConfigCheck::mailerProblems((string) config('mail.default'), $visited));
        }

        if ($production && config('app.debug') === true) {
            $failures[] = 'app.debug is on: error pages disclose environment variables and query bindings.';
        }

        if ($production && ! filter_var(config('session.secure'), FILTER_VALIDATE_BOOL)) {
            $failures[] = 'session.secure is not set: the session cookie will be sent over plain HTTP.';
        }

        // Keys committed to this repository. Anyone with it can forge signed URLs
        // and decrypt cookies minted with them.
        if ($production && ProductionConfigCheck::isPublishedKey(config('app.key'))) {
            $failures[] = 'app.key is a published repository key: run `php artisan key:generate`.';
        }

        if ($production && ProductionConfigCheck::publishedPreviousKeyInUse()) {
            $failures[] = 'app.previous_keys lists a published repository key: remove it from APP_PREVIOUS_KEYS.';
        }

        if ($production && in_array(config('backup.backup.password'), [null, ''], true)) {
            $failures[] = 'Backup archives are unencrypted: set BACKUP_ARCHIVE_PASSWORD.';
        }

        if (StoredFile::isPublicDisk((string) config('uploads.default_disk'))) {
            $failures[] = 'uploads.default_disk is public: a caller that forgets to choose will publish the file.';
        }

        try {
            PersonalDataRegistry::validate();
        } catch (Throwable $e) {
            $failures[] = 'Personal data registry is invalid: '.$e->getMessage();
        }

        foreach (['audit.retention.days', 'privacy.retention.operational_days', 'privacy.retention.export_days'] as $key) {
            if ((int) config($key) <= 0) {
                $warnings[] = "{$key} is 0: that class of data is kept indefinitely.";
            }
        }

        $minimum = (array) config('privacy.minimum_retention', []);
        $floor = (int) ($minimum['days'] ?? 0);
        $citation = filled($minimum['citation'] ?? null) ? " ({$minimum['citation']})" : '';

        foreach ((array) ($minimum['keys'] ?? []) as $key) {
            $days = (int) config((string) $key);

            if ($floor > 0 && $days > 0 && $days < $floor) {
                $warnings[] = "{$key} is {$days} days, below the {$floor}-day minimum{$citation}.";
            }
        }

        if ($production && config('telescope.enabled')) {
            $warnings[] = 'Telescope is enabled in production: it records request payloads.';
        }

        foreach ($warnings as $warning) {
            $this->components->warn($warning);
        }

        // Dormant: a finding is still worth seeing, but it is not yet this
        // project's problem, so it must not be the thing that fails a build.
        if (! config('privacy.enabled')) {
            foreach ($failures as $failure) {
                $this->components->warn($failure);
            }

            $this->components->info(
                $failures === [] && $warnings === []
                    ? 'No data-protection configuration hazards found (privacy module dormant).'
                    : 'Privacy module is dormant, so the above is advisory. Enable it with PRIVACY_ENABLED=true — see docs/foundation/privacy.md.'
            );

            return self::SUCCESS;
        }

        foreach ($failures as $failure) {
            $this->components->error($failure);
        }

        if ($failures !== []) {
            return self::FAILURE;
        }

        $this->components->info('No data-protection configuration hazards found.');

        return self::SUCCESS;
    }
}
