<?php

declare(strict_types=1);

namespace App\Models;

use App\Contracts\ErasesCustomerData;
use App\Contracts\PersonalDataSubject;
use App\Contracts\PurgesExternalState;
use App\Traits\HasUuid;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * A file a token holder staged through the API and has not attached to a record
 * yet. `uuid` is the `upload_token` the client submits later. Expired rows are
 * removed by `uploads:prune-api`, and deleting a row deletes its file.
 *
 * Not Auditable: the rows are short-lived and their file names are personal data
 * that must not be copied into the audit log.
 *
 * @property string $uuid
 * @property string $type
 * @property string $disk
 * @property string $path
 * @property string $original_name
 * @property string $mime
 * @property int $size
 * @property CarbonImmutable $expires_at
 *
 * @mixin IdeHelperApiUpload
 */
#[Fillable([
    'owner_type',
    'owner_id',
    'type',
    'disk',
    'path',
    'original_name',
    'mime',
    'size',
    'expires_at',
])]
final class ApiUpload extends Model implements ErasesCustomerData, PurgesExternalState
{
    /** @use HasFactory<\Database\Factories\ApiUploadFactory> */
    use HasFactory, HasUuid;

    public static function customerDataLabel(): string
    {
        return 'staged_uploads';
    }

    public static function countCustomerData(Customer $customer): int
    {
        return self::ownedBy($customer)->count();
    }

    public static function eraseCustomerData(Customer $customer): int
    {
        $erased = 0;

        // One by one, so the `deleted` hook removes each file.
        foreach (self::ownedBy($customer)->lazyById() as $upload) {
            $upload->delete();
            $erased++;
        }

        return $erased;
    }

    public static function purgeExternalState(PersonalDataSubject $subject): int
    {
        if (! $subject instanceof Model) {
            return 0;
        }

        $purged = 0;

        foreach (self::ownedBy($subject)->lazyById() as $upload) {
            $upload->deleteFiles();
            $purged++;
        }

        return $purged;
    }

    /** Only a directory of ours: a stray path must never widen the delete. */
    public function deleteFiles(): void
    {
        if (str_starts_with($this->path, 'api-uploads/')) {
            Storage::disk($this->disk)->deleteDirectory(dirname($this->path));
        }
    }

    /** @return MorphTo<Model, $this> */
    public function owner(): MorphTo
    {
        return $this->morphTo();
    }

    protected static function booted(): void
    {
        self::deleted(function (self $upload): void {
            DB::afterCommit(fn () => $upload->deleteFiles());
        });
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'size' => 'integer',
            'expires_at' => 'datetime',
        ];
    }

    /** @return Builder<self> */
    private static function ownedBy(Model $owner): Builder
    {
        return self::query()->whereMorphedTo('owner', $owner);
    }
}
