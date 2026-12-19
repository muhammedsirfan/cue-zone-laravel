<?php

declare(strict_types=1);

namespace App\Models;

use App\Contracts\ErasesPersonalData;
use App\Contracts\ExportsPersonalData;
use App\Contracts\PersonalDataSubject;
use App\Contracts\PurgesExternalState;
use App\Enums\ExportStatus;
use App\Support\Exports\QueuedExports;
use App\Traits\HasPersonalData;
use App\Traits\HasUuid;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * A table export built in the background. The file is a complete copy of what
 * the requester was allowed to read, so it is private, owner-only and short-lived.
 *
 * @property ExportStatus $status
 * @property array{filter?: array<string, mixed>, sort?: string|null} $filters
 * @property string|null $path
 * @property CarbonImmutable|null $expires_at
 * @property CarbonImmutable|null $created_at
 *
 * @mixin IdeHelperDataExport
 */
#[Fillable(['user_id', 'impersonator_id', 'key', 'format', 'filters', 'status', 'rows', 'disk', 'path', 'expires_at'])]
final class DataExport extends Model implements ErasesPersonalData, ExportsPersonalData, PurgesExternalState
{
    /** @use HasFactory<\Database\Factories\DataExportFactory> */
    use HasFactory, HasPersonalData, HasUuid, Prunable;

    /** Erasure deletes the files here; pruning deletes them in {@see pruning()}. */
    public static function purgeExternalState(PersonalDataSubject $subject): int
    {
        $purged = 0;

        // Fails the open ones first, so a job that finishes after this point finds its
        // row no longer Running, updates nothing and deletes its own file.
        self::query()
            ->where('user_id', $subject->getKey())
            ->whereIn('status', [ExportStatus::Queued, ExportStatus::Running])
            ->update(['status' => ExportStatus::Failed]);

        foreach (self::query()->where('user_id', $subject->getKey())->cursor() as $export) {
            $purged += $export->deleteFile() ? 1 : 0;
        }

        return $purged;
    }

    public function isDownloadable(): bool
    {
        return $this->status === ExportStatus::Ready
            && $this->path === QueuedExports::pathFor($this)
            && $this->expires_at?->isFuture() === true;
    }

    public function deleteFile(): bool
    {
        $recorded = $this->path !== null;

        // A run that has not finished has no path yet, but may already have written its file.
        $deleted = Storage::disk($this->disk)->delete($this->path ?? QueuedExports::pathFor($this));

        if ($recorded) {
            $this->forceFill(['path' => null])->saveQuietly();
        }

        return $recorded && $deleted;
    }

    /** @return Builder<self> */
    public function prunable(): Builder
    {
        return self::query()
            ->where('expires_at', '<=', now())
            ->orWhere('created_at', '<', now()->subDays((int) config('exports.ttl_days')));
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Not the trait's default, which also asks for trashed rows; this model
     * never soft-deletes.
     *
     * @return Builder<self>
     */
    protected static function personalDataQuery(PersonalDataSubject $subject): Builder
    {
        return self::query()->where('user_id', $subject->getKey());
    }

    /** @return list<string> */
    protected static function personalDataExcept(): array
    {
        return ['id', 'disk', 'path', 'impersonator_id'];
    }

    /**
     * What a viewer may list or download. An export made while impersonating is
     * the impersonator's work in someone else's name, so it stays visible only
     * to the account owner's session when that same impersonator is back.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    #[Scope]
    protected function visibleTo(Builder $query, User $user, int|string|null $impersonatorId): Builder
    {
        return $query->where('user_id', $user->getKey())
            ->where(fn (Builder $inner) => $inner->whereNull('impersonator_id')
                ->when($impersonatorId !== null, fn (Builder $q) => $q->orWhere('impersonator_id', $impersonatorId)));
    }

    protected function pruning(): void
    {
        $this->deleteFile();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'filters' => 'array',
            'status' => ExportStatus::class,
            'expires_at' => 'datetime',
        ];
    }
}
