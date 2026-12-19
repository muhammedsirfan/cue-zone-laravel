<?php

declare(strict_types=1);

namespace App\Support\Uploads;

use App\Enums\FoundationApiError;
use App\Models\ApiUpload;
use App\Support\Api\ApiException;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Staging for token holders (customers, or a project's own identity), the API
 * counterpart of the web `UploadController` and `FileStore::promote()`. Same
 * invariants: the type's rules were checked before this runs, metadata is
 * stripped before anything is stored, and a token is single use.
 */
final class ApiUploads
{
    /** Most staged files one owner may hold that are not yet attached or pruned; expired rows count until the prune removes their file. */
    private const int MAX_PENDING = 20;

    private const int LOCK_WAIT_SECONDS = 5;

    public static function stage(Model $owner, string $type, UploadedFile $file): ApiUpload
    {
        $uploadType = UploadType::make($type);
        $uuid = (string) Str::uuid();
        $disk = (string) config('uploads.temp_disk', 'local');
        $filename = $uploadType->safeFilename($file);
        $path = "api-uploads/{$uuid}/{$filename}";

        // The request's own temp file is stripped, not a stored copy, so no
        // unstripped original is ever left in `api-uploads/`.
        ImageProcessor::processLocalFile((string) $file->getRealPath(), $uploadType->maxWidth(), $uploadType->maxHeight(), $uploadType->optimizes(), pathinfo($filename, PATHINFO_EXTENSION));

        $file->storeAs("api-uploads/{$uuid}", $filename, ['disk' => $disk, 'visibility' => 'private']);

        try {
            return Cache::lock("api-uploads:{$owner->getMorphClass()}:{$owner->getKey()}", 10)->block(self::LOCK_WAIT_SECONDS, function () use ($owner, $type, $uuid, $disk, $path, $file): ApiUpload {
                if (ApiUpload::query()->whereMorphedTo('owner', $owner)->count() >= self::MAX_PENDING) {
                    throw ValidationException::withMessages([
                        'file' => __('You have too many uploads waiting to be attached. Attach or discard some before uploading more.'),
                    ]);
                }

                return ApiUpload::query()->create([
                    'uuid' => $uuid,
                    'owner_type' => $owner->getMorphClass(),
                    'owner_id' => $owner->getKey(),
                    'type' => $type,
                    'disk' => $disk,
                    'path' => $path,
                    'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                    'mime' => (string) $file->getMimeType(),
                    'size' => (int) Storage::disk($disk)->size($path),
                    'expires_at' => now()->addHours((int) config('uploads.api_ttl_hours', 24)),
                ]);
            });
        } catch (Throwable $e) {
            Storage::disk($disk)->deleteDirectory("api-uploads/{$uuid}");

            // Another upload of the same owner held the lock for the whole wait: busy, not broken.
            throw $e instanceof LockTimeoutException
                ? ApiException::of(FoundationApiError::TooManyRequests, ['retry_after' => self::LOCK_WAIT_SECONDS])
                : $e;
        }
    }

    /**
     * Move a staged file to its permanent home and consume the token. The token
     * must belong to `$owner`, match `$type` and be unexpired, else the same 404
     * as an unknown one. The locked row makes it single use under parallel calls.
     *
     * Like `FileStore::promote()`, pass every disk to one call.
     *
     * @param  string|array<int, string>|null  $disks  Defaults to `uploads.default_disk`.
     * @return ($disks is array ? array<string, string> : string)
     *
     * @throws ModelNotFoundException
     */
    public static function promote(string $token, string $type, Model $owner, string|array|null $disks = null): string|array
    {
        if (! Str::isUuid($token)) {
            throw (new ModelNotFoundException)->setModel(ApiUpload::class);
        }

        $references = DB::transaction(function () use ($token, $type, $owner, $disks): array {
            $upload = ApiUpload::query()
                ->where('uuid', $token)
                ->whereMorphedTo('owner', $owner)
                ->where('type', $type)
                ->where('expires_at', '>', now())
                ->lockForUpdate()
                ->firstOrFail();

            $staging = new StoredFile($upload->disk, $upload->path);

            if (! $staging->exists()) {
                throw (new ModelNotFoundException)->setModel(ApiUpload::class);
            }

            $references = FileStore::copyStaged($staging, $type, $upload->uuid, basename($upload->path), $disks);
            $upload->delete();

            return $references;
        });

        return is_array($disks) ? $references : (string) reset($references);
    }
}
