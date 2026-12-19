<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Enums\FoundationEntity;
use App\Helpers\GateHelper;
use App\Helpers\Toast;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateBackupScheduleRequest;
use App\Jobs\RunBackupJob;
use App\Models\BackupSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Backup\BackupDestination\Backup;
use Spatie\Backup\BackupDestination\BackupDestination;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class BackupController extends Controller
{
    /**
     * Settings › Backups: schedule form + (deferred) backup list & health.
     */
    public function edit(): Response
    {
        GateHelper::read(FoundationEntity::Backups);

        return Inertia::render('settings/backups', [
            'schedule' => $this->schedulePayload(),
            // `rescue` so an unreachable/misconfigured backup disk degrades to an
            // empty panel rather than breaking the whole settings page.
            'backups' => Inertia::defer(fn (): array => $this->backupsPayload(), rescue: true),
        ]);
    }

    /**
     * Queue an on-demand backup; progress streams over Reverb (BackupStatusUpdated).
     */
    public function run(Request $request): RedirectResponse
    {
        GateHelper::create(FoundationEntity::Backups);

        RunBackupJob::dispatch($request->user());

        Toast::info('Backup started. You will be notified when it finishes.');

        return back();
    }

    /**
     * Persist the UI-managed backup schedule (read by routes/foundation/console.php).
     */
    public function updateSchedule(UpdateBackupScheduleRequest $request): RedirectResponse
    {
        BackupSetting::current()->update($request->validated());

        Toast::success('Backup schedule updated.');

        return back();
    }

    public function download(Request $request): StreamedResponse
    {
        GateHelper::read(FoundationEntity::Backups);

        $backup = $this->findBackup((string) $request->query('path'));

        return Storage::disk($this->diskName())->download($backup->path());
    }

    public function destroy(Request $request): RedirectResponse
    {
        GateHelper::delete(FoundationEntity::Backups);

        $this->findBackup((string) $request->input('path'))->delete();

        Toast::success('Backup deleted successfully.');

        return back();
    }

    /**
     * @return array{
     *     items: list<array{path: string, size: int, date: string}>,
     *     health: array{count: int, healthy: bool, newest_at: ?string, total_size: int}
     * }
     */
    private function backupsPayload(): array
    {
        $destination = $this->destination();
        $backups = $destination->backups();

        $items = $backups
            ->map(static fn (Backup $backup): array => [
                'path' => $backup->path(),
                'size' => (int) $backup->sizeInBytes(),
                'date' => $backup->date()->toIso8601String(),
            ])
            ->values()
            ->all();

        $newest = $destination->newestBackup();

        return [
            'items' => $items,
            'health' => [
                'count' => $backups->count(),
                'healthy' => $newest instanceof Backup,
                'newest_at' => $newest?->date()->toIso8601String(),
                'total_size' => (int) $destination->usedStorage(),
            ],
        ];
    }

    /**
     * @return array{enabled: bool, frequency: string, time: string, day_of_week: ?int, day_of_month: ?int, keep_days: int}
     */
    private function schedulePayload(): array
    {
        $setting = BackupSetting::current();

        return [
            'enabled' => $setting->enabled,
            'frequency' => $setting->frequency->value,
            'time' => $setting->time,
            'day_of_week' => $setting->day_of_week,
            'day_of_month' => $setting->day_of_month,
            'keep_days' => $setting->keep_days,
        ];
    }

    /**
     * Resolve a backup by its stored path, guarding against arbitrary paths.
     */
    private function findBackup(string $path): Backup
    {
        $backup = $this->destination()
            ->backups()
            ->first(static fn (Backup $backup): bool => $backup->path() === $path);

        abort_if($backup === null, 404);

        return $backup;
    }

    private function destination(): BackupDestination
    {
        return BackupDestination::create($this->diskName(), $this->backupName());
    }

    private function diskName(): string
    {
        return config('backup.backup.destination.disks')[0] ?? 'local';
    }

    private function backupName(): string
    {
        return config('backup.backup.name');
    }
}
