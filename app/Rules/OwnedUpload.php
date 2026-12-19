<?php

declare(strict_types=1);

namespace App\Rules;

use App\Models\StoredUpload;
use App\Support\Uploads\StoredFile;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * An upload the submitting user is entitled to use.
 *
 * The file fields submit one of two shapes: a bare `file_token` for something
 * uploaded in this session, or the stored `disk:path` reference when an edit
 * leaves an existing file unchanged. Both have to be accepted, or editing a
 * record without touching its attachment would fail validation.
 *
 * The reference case is the one that needs scoping. `FileStore::promote()`
 * returns an already-stored reference untouched, and the mail channel resolves
 * it with no ownership check of its own — so without this, a sender could attach
 * any file the application had ever stored, including another user's private
 * document, simply by typing its reference.
 */
final class OwnedUpload implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || $value === '') {
            $fail('The :attribute field must be an uploaded file.')->translate();

            return;
        }

        // A fresh upload token. Ownership is enforced at promotion time, which
        // scopes the `temporary_files` row by user.
        if (Str::isUuid($value)) {
            return;
        }

        $file = StoredFile::parse($value);

        if (! $file instanceof StoredFile) {
            $fail('The :attribute field must be an uploaded file.')->translate();

            return;
        }

        $userId = Auth::id();

        // Without this, `where('user_id', null)` compiles to `user_id IS NULL` and
        // would match an orphaned row (`user_id` is nullable via nullOnDelete) —
        // so the rule would PASS in any console or queue context.
        if ($userId === null) {
            $fail('The :attribute field must be a file you uploaded.')->translate();

            return;
        }

        $owned = StoredUpload::query()
            ->where('reference', $file->reference())
            ->where('user_id', $userId)
            ->exists();

        if (! $owned) {
            $fail('The :attribute field must be a file you uploaded.')->translate();
        }
    }
}
