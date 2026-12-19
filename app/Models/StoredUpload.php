<?php

declare(strict_types=1);

namespace App\Models;

use App\Contracts\ErasesPersonalData;
use App\Contracts\ExportsPersonalData;
use App\Contracts\PersonalDataSubject;
use App\Contracts\PurgesExternalState;
use App\Enums\ErasureTier;
use App\Support\Uploads\StoredFile;
use App\Traits\HasPersonalData;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A file that has been promoted out of staging into permanent storage.
 *
 * It exists to answer one question the filesystem cannot: WHO put this file
 * there. Editor HTML is author-controlled, so when an image disappears from a
 * body we must know whether the acting user is entitled to delete it — see
 * {@see \App\Helpers\FileHelper::deleteRemovedPromotedImages()}.
 *
 * @property string $reference The canonical `disk:path` reference.
 * @property string $type
 * @property int|null $user_id
 *
 * @mixin IdeHelperStoredUpload
 */
#[Fillable([
    'reference',
    'type',
    'user_id',
])]
final class StoredUpload extends Model implements ErasesPersonalData, ExportsPersonalData, PurgesExternalState
{
    /** @use HasFactory<\Database\Factories\StoredUploadFactory> */
    use HasFactory, HasPersonalData;

    /**
     * Only files ABOUT the person are deleted; everything else is detached.
     *
     * A product image or an editor image inside someone's page is a business
     * asset the person merely uploaded, and destroying it would break a record
     * that has nothing to do with them. Detaching clears the only personal data
     * the row actually holds — the `user_id` that `nullOnDelete` was meant to
     * clear and never did, because a user only ever soft-deletes.
     */
    public static function erasureTier(): ErasureTier
    {
        // Identity, not Operational: uploads must never be swept by the nightly
        // retention job. Deleting a departed colleague's product photographs 90
        // days after their account closed is data destruction, not minimisation.
        return ErasureTier::Identity;
    }

    public static function erasePersonalData(PersonalDataSubject $subject): int
    {
        $personal = self::personalTypes();

        $detached = self::query()
            ->where('user_id', $subject->getKey())
            ->whereNotIn('type', $personal)
            ->update(['user_id' => null]);

        $deleted = self::query()
            ->where('user_id', $subject->getKey())
            ->whereIn('type', $personal)
            ->delete();

        return $detached + $deleted;
    }

    /** The blobs behind the rows this erasure deletes — the personal data itself. */
    public static function purgeExternalState(PersonalDataSubject $subject): int
    {
        if (! config('privacy.delete_uploaded_files', true)) {
            return 0;
        }

        $purged = 0;

        $uploads = self::query()
            ->where('user_id', $subject->getKey())
            ->whereIn('type', self::personalTypes())
            ->cursor();

        foreach ($uploads as $upload) {
            $file = StoredFile::parse($upload->reference);

            // The whole folder, not just the one file. Every upload gets its own
            // token directory and derivatives are written as siblings with no
            // `stored_uploads` row, so deleting the reference alone left a 120px
            // copy of the same face on disk — and in every backup.
            if (! $file instanceof StoredFile) {
                // A reference that no longer parses, which means its disk was
                // dropped from config/filesystems.php. Counting it would
                // overstate what the erasure receipt says was destroyed.
                continue;
            }

            // Every disk the file was promoted to, not just the one this row names:
            // a derivative can be written to a different disk from its source.
            foreach (array_unique([$file->disk, (string) config('uploads.public_disk'), (string) config('uploads.private_disk')]) as $disk) {
                new StoredFile($disk, $file->path)->filesystem()->deleteDirectory($file->directory());
            }

            $purged++;
        }

        return $purged;
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return list<string> */
    private static function personalTypes(): array
    {
        return array_values((array) config('privacy.personal_upload_types', []));
    }
}
