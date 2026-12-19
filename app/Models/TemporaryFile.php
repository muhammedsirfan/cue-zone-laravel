<?php

declare(strict_types=1);

namespace App\Models;

use App\Contracts\ErasesPersonalData;
use App\Contracts\ExportsPersonalData;
use App\Contracts\PersonalDataSubject;
use App\Contracts\PurgesExternalState;
use App\Traits\HasPersonalData;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

/**
 * A file that has been uploaded to the temporary directory but is not yet
 * linked to a permanent record. Promoted on form submission, or pruned after
 * 24 hours by {@see \App\Console\Commands\PruneTemporaryFiles}.
 *
 * @property int|null $user_id
 * @property string $folder
 * @property string $filename
 *
 * @mixin IdeHelperTemporaryFile
 */
#[Fillable([
    'user_id',
    'folder',
    'filename',
])]
final class TemporaryFile extends Model implements ErasesPersonalData, ExportsPersonalData, PurgesExternalState
{
    /** @use HasFactory<\Database\Factories\TemporaryFileFactory> */
    use HasFactory, HasPersonalData;

    /** Staged bytes live on the temp disk, so the rows alone are not the whole story. */
    public static function purgeExternalState(PersonalDataSubject $subject): int
    {
        $disk = Storage::disk((string) config('uploads.temp_disk', 'local'));
        $purged = 0;

        foreach (self::query()->where('user_id', $subject->getKey())->cursor() as $temporary) {
            $disk->deleteDirectory($temporary->temporaryDirectory());
            $purged++;
        }

        return $purged;
    }

    public function temporaryDirectory(): string
    {
        return "uploads/tmp/{$this->folder}";
    }

    public function temporaryPath(): string
    {
        return "{$this->temporaryDirectory()}/{$this->filename}";
    }

    /**
     * A short-lived signed URL the owner can preview this staged file through.
     *
     * Staged files live on a private disk, so this is the only way to see one.
     * The signature expires; the route also re-checks ownership, because a
     * signature proves where a URL came from, not who is holding it.
     */
    public function previewUrl(): string
    {
        return URL::temporarySignedRoute(
            'files.staged',
            now()->addMinutes((int) config('uploads.signed_url_ttl', 30)),
            ['token' => $this->folder],
        );
    }
}
