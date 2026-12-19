<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\TemporaryFile;
use App\Support\Uploads\ImageProcessor;
use App\Support\Uploads\StoredFile;
use App\Support\Uploads\UploadType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Generic, authenticated direct-upload endpoint. Accepts a single `file` plus a
 * `type` (e.g. "avatar", "document") that selects a rule set from
 * `config/uploads.php`. The file is staged on the PRIVATE temp disk as
 * `uploads/tmp/{token}/{filename}`, a {@see TemporaryFile} row is created, and
 * the returned `file_token` is what the owning form submits later.
 *
 * The returned `url` is a short-lived signed link scoped to the uploader — a
 * staged file is never world-readable, not even for the prune window.
 */
final class UploadController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        // Validate the type first so an unknown context can never smuggle a file
        // past validation via a missing rule set.
        $request->validate([
            'type' => ['required', 'string', Rule::in(UploadType::names())],
        ]);

        $type = UploadType::make((string) $request->input('type'));

        // Before the file is looked at, so a user who may not stage this type
        // cannot fill their pending quota or spend decode time with it.
        abort_if($type->permission() !== null && $request->user()?->can($type->permission()) !== true, 403);

        $request->validate(['file' => $type->rules()]);

        $userId = $request->user()?->id;

        $this->guardPendingQuota($userId);

        /** @var UploadedFile $file */
        $file = $request->file('file');

        $token = Str::uuid()->toString();
        // Never the client's extension: `mimes` validates contents, not the
        // name, so a real PNG called `evil.html` would otherwise be stored as
        // HTML and served from our own origin.
        $filename = $type->safeFilename($file);

        $disk = (string) config('uploads.temp_disk', 'local');

        // Strip metadata, resize and compress the request's own temp file, once,
        // before anything is stored: a refused image or a fatal error mid-way then
        // leaves no unstripped copy in staging, where no row would ever prune it.
        ImageProcessor::processLocalFile((string) $file->getRealPath(), $type->maxWidth(), $type->maxHeight(), $type->optimizes(), pathinfo($filename, PATHINFO_EXTENSION));

        $file->storeAs("uploads/tmp/{$token}", $filename, [
            'disk' => $disk,
            'visibility' => 'private',
        ]);

        $staged = new StoredFile($disk, "uploads/tmp/{$token}/{$filename}");

        $temporary = TemporaryFile::query()->create([
            'user_id' => $userId,
            'folder' => $token,
            'filename' => $filename,
        ]);

        return response()->json([
            'file_token' => $token,
            'filename' => $filename,
            'url' => $temporary->previewUrl(),
            // Size after any resize/optimize, so the UI shows the real stored size.
            'size' => $staged->filesystem()->size($staged->path),
        ], 201);
    }

    /**
     * Refuse a new upload once a user is sitting on too many unclaimed files.
     *
     * The throttle limits rate; this limits the standing total, so an account
     * cannot accumulate disk usage faster than the daily pruner reclaims it.
     */
    private function guardPendingQuota(?int $userId): void
    {
        $limit = (int) config('uploads.max_pending_per_user', 50);

        if ($userId === null || $limit <= 0) {
            return;
        }

        $pending = TemporaryFile::query()->where('user_id', $userId)->count();

        if ($pending >= $limit) {
            throw ValidationException::withMessages([
                'file' => "You have {$pending} uploads still waiting to be attached to a form. Submit or discard some before uploading more.",
            ]);
        }
    }
}
