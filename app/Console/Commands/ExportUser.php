<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use App\Support\Privacy\UserDataExporter;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Laravel\Telescope\Telescope;

/** Answers an access request from the console. */
#[Description('Export everything held about a user as JSON')]
#[Signature('app:export-user
    {user : id, uuid or email address}
    {--path= : Where to write the file; defaults to storage/app/exports}')]
final class ExportUser extends Command
{
    public function handle(UserDataExporter $exporter): int
    {
        // Telescope records a command's arguments when it terminates — which for
        // these is the address of the person being erased or exported, written
        // back after the purge has already run. Nothing about these commands
        // belongs in a debugging feed.
        if (class_exists(Telescope::class)) {
            Telescope::stopRecording();
        }

        $identifier = (string) $this->argument('user');

        $user = User::query()
            ->withTrashed()
            ->where('uuid', $identifier)
            ->orWhere('email', $identifier)
            ->orWhere('id', is_numeric($identifier) ? (int) $identifier : 0)
            ->first();

        if (! $user instanceof User) {
            $this->components->error('No such user.');

            return self::FAILURE;
        }

        // storage/app/exports, not app/private: private uploads are swept into
        // every backup, and an access response must not acquire a second
        // retention period longer than the request it answered. The directory is
        // excluded in config/backup.php.
        $directory = (string) config('privacy.export_path', storage_path('app/exports'));
        $path = (string) ($this->option('path') ?? $directory.'/'.$exporter->filename($user));

        File::ensureDirectoryExists(dirname($path));
        // THROW_ON_ERROR: json_encode returns false on malformed UTF-8, which
        // file_put_contents would happily write as an empty file while the
        // command still reported success — a silently blank access
        // response is worse than a failed one.
        File::put($path, json_encode(
            $exporter->toArray($user),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
        ));

        $this->components->info("Written to {$path}");
        $this->components->warn('This file is a complete copy of one person\'s data. Delete it once delivered.');

        return self::SUCCESS;
    }
}
