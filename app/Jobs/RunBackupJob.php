<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Events\BackupStatusUpdated;
use App\Models\User;
use App\Notifications\BackupCompleted;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Artisan;
use Throwable;

/**
 * Runs `backup:run` off the request thread and streams progress to the user
 * who triggered it via {@see BackupStatusUpdated} (Reverb). Dispatched from
 * BackupController@run.
 *
 * The final outcome is additionally sent as a {@see BackupCompleted}
 * notification, so a user who navigated away from Settings › Backups still
 * hears about it.
 */
final class RunBackupJob implements ShouldBeUnique, ShouldQueue
{
    use \Illuminate\Foundation\Queue\Queueable;

    public int $timeout = 1800;

    /**
     * On the long queue: a 1800s timeout outlives the default connection's 90s
     * `retry_after`, which would otherwise hand this to a second worker mid-run
     * — two `backup:run` processes writing the same archive.
     */
    public function __construct(public readonly User $user)
    {
        $this->onQueue(config('queue.long_queue'));

        if ($connection = config('queue.long_connection')) {
            $this->onConnection($connection);
        }
    }

    public function uniqueFor(): int
    {
        return 3600;
    }

    public function handle(): void
    {
        BackupStatusUpdated::dispatch($this->user, 'running', 'Backup started…');

        try {
            $exitCode = Artisan::call('backup:run', ['--isolated' => 2]);

            if ($exitCode === 2) {
                $this->announce(false, 'A backup is already running.');

                return;
            }

            if ($exitCode === 0) {
                $this->announce(true, 'Backup completed successfully.');

                return;
            }

            $this->announce(false, 'Backup failed. Check the logs for details.');
        } catch (Throwable $e) {
            report($e);
            $this->announce(false, 'Backup failed. Check the application log for details.');
        }
    }

    public function failed(Throwable $exception): void
    {
        report($exception);

        // The message, not the exception: spatie/laravel-backup failures quote
        // absolute paths and remote-disk errors, and this text is both broadcast
        // and persisted in a durable notification row.
        $this->announce(false, 'Backup failed. Check the application log for details.');
    }

    /**
     * Publish a terminal outcome on both channels: the event updates the
     * Backups screen in place, the notification reaches the user anywhere.
     */
    private function announce(bool $successful, string $message): void
    {
        BackupStatusUpdated::dispatch($this->user, $successful ? 'success' : 'failed', $message);

        $this->user->notify(new BackupCompleted($successful, $message));
    }
}
