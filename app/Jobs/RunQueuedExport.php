<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Contracts\QueuedExport;
use App\Enums\ExportStatus;
use App\Models\DataExport;
use App\Models\User;
use App\Notifications\ExportReady;
use App\Support\Audit\SecurityAudit;
use App\Support\DataTable\CsvWriter;
use App\Support\DataTable\DataTableExport;
use App\Support\Exports\QueuedExports;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Excel as ExcelWriter;
use Maatwebsite\Excel\Facades\Excel;
use Throwable;

/**
 * Builds one {@see DataExport} into its private file.
 *
 * Takes the id, not the model: an erasure may delete the row while the job waits,
 * and a job that cannot find it has nothing left to do. Tried once, because a
 * retry after a partial write would only repeat the same query.
 */
final class RunQueuedExport implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /** Outlives the default connection's `retry_after`; see {@see RunBackupJob}. */
    public int $timeout = 1800;

    public function __construct(public readonly int $exportId)
    {
        $this->onQueue(config('queue.long_queue'));

        if ($connection = config('queue.long_connection')) {
            $this->onConnection($connection);
        }
    }

    public function handle(): void
    {
        $export = DataExport::query()->find($this->exportId);

        if (! $export instanceof DataExport || $export->status !== ExportStatus::Queued) {
            return;
        }

        $user = $export->user;
        $definition = QueuedExports::find($export->key);

        // Permission is judged when the work runs, not only when it was asked
        // for: a role removed while the job waited must not still yield the data.
        if (! $user instanceof User || ! $definition instanceof QueuedExport || ! QueuedExports::permits($definition, $user)) {
            $export->update(['status' => ExportStatus::Failed]);

            return;
        }

        // Conditional, like the finish below: an erasure that failed the row since the
        // check above must not be undone.
        $started = DataExport::query()
            ->whereKey($export->getKey())
            ->where('status', ExportStatus::Queued)
            ->update(['status' => ExportStatus::Running]);

        if ($started === 0) {
            return;
        }

        $export->forceFill(['status' => ExportStatus::Running])->syncOriginal();

        $path = QueuedExports::pathFor($export);

        try {
            $rows = $this->build($export, $definition, $user, $path);
        } catch (Throwable $e) {
            Storage::disk($export->disk)->delete($path);
            $export->update(['status' => ExportStatus::Failed]);
            report($e);

            return;
        }

        $ready = [
            'status' => ExportStatus::Ready,
            'rows' => $rows,
            'path' => $path,
            'expires_at' => now()->addDays((int) config('exports.ttl_days')),
        ];

        // An erasure that deleted the row mid-build would otherwise leave a file
        // nothing points at, so nothing would ever prune it.
        $finished = DataExport::query()
            ->whereKey($export->getKey())
            ->where('status', ExportStatus::Running)
            ->update($ready);

        if ($finished === 0) {
            Storage::disk($export->disk)->delete($path);

            return;
        }

        $export->forceFill($ready)->syncOriginal();

        SecurityAudit::record($definition->key().'.exported', $user, [
            'format' => $export->format,
            'filters' => array_keys((array) ($export->filters['filter'] ?? [])),
            'sort' => $export->filters['sort'] ?? null,
            'rows' => $rows,
            'queued' => true,
            'impersonator_id' => $export->impersonator_id,
        ], $user);

        $user->notify(new ExportReady($export));
    }

    public function failed(?Throwable $exception): void
    {
        DataExport::query()
            ->whereKey($this->exportId)
            ->whereIn('status', [ExportStatus::Queued, ExportStatus::Running])
            ->update(['status' => ExportStatus::Failed]);
    }

    private function build(DataExport $export, QueuedExport $definition, User $user, string $path): int
    {
        $query = $definition->query($user, (array) ($export->filters['filter'] ?? []), $export->filters['sort'] ?? null);
        $columns = $definition->columns();
        $rows = $query->count();
        $eagerLoads = $query->getEagerLoads();

        if ($export->format === 'xlsx') {
            Excel::store(
                new DataTableExport($query, $columns, $definition->row(...), $eagerLoads),
                $path,
                $export->disk,
                ExcelWriter::XLSX,
            );

            return $rows;
        }

        $handle = tmpfile();
        fwrite($handle, CsvWriter::BOM);
        CsvWriter::write($handle, array_values($columns));

        foreach ($query->cursor()->chunk(500) as $chunk) {
            $models = new Collection($chunk->all());

            if ($eagerLoads !== []) {
                $models->load($eagerLoads);
            }

            foreach ($models as $record) {
                $row = $definition->row($record);

                CsvWriter::write($handle, array_map(
                    static fn (string $attribute): string => CsvWriter::cell($row[$attribute] ?? null),
                    array_keys($columns),
                ));
            }
        }

        rewind($handle);
        Storage::disk($export->disk)->put($path, $handle);
        fclose($handle);

        return $rows;
    }
}
