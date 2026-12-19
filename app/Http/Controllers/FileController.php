<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\StoredUpload;
use App\Models\TemporaryFile;
use App\Support\Uploads\PdfHeaders;
use App\Support\Uploads\StoredFile;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Serves files that are not reachable from the public web root.
 *
 * Two cases: a STAGED upload, which is previewed by its owner between being
 * picked and the form being submitted, and a PERMANENT file on a private disk.
 * Files on a public disk never reach here — the web server serves those
 * directly, so image-heavy pages pay nothing for this route existing.
 *
 * Both routes are signed and authenticated. Signing proves the URL was minted
 * by us and has not expired; it says nothing about who is holding it, which is
 * why the staged route also checks ownership.
 */
final class FileController extends Controller
{
    /**
     * Preview a staged upload.
     *
     * A leaked or guessed signed link is not enough: the row must belong to the
     * requesting user, so one account can never preview another's staged file.
     */
    public function staged(Request $request, string $token): StreamedResponse
    {
        $temporary = TemporaryFile::query()
            ->where('folder', $token)
            ->where('user_id', $request->user()?->id)
            ->firstOrFail();

        $file = new StoredFile(
            (string) config('uploads.temp_disk', 'local'),
            $temporary->temporaryPath(),
        );

        abort_unless($file->exists(), 404);

        return $this->stream($file, $temporary->filename);
    }

    /**
     * Serve a permanent file from a private disk.
     *
     * The reference is rebuilt through {@see StoredFile::parse()} rather than
     * trusted from the URL, so a tampered path cannot escape `uploads/`. The
     * signature is the second lock, and the policy below is the third: a signed
     * link is a bearer token, so without an ownership check any account holding
     * a forwarded URL could read any file on any private disk.
     */
    public function show(Request $request, string $disk, string $path): StreamedResponse
    {
        $file = StoredFile::parse("{$disk}:{$path}");

        abort_if(! $file instanceof StoredFile || ! $file->exists(), 404);

        // Matched on the folder, not the exact reference: only moveToPermanent()
        // records a StoredUpload, so a thumbnail has no row of its own. Every
        // derivative is a sibling of its source, so the folder is what they share.
        // Left-anchored, keeping the index on `reference` usable.
        // `_` is a LIKE wildcard and is legal in a disk name, so a disk called
        // `s3_private` would otherwise also match `s3xprivate`.
        $prefix = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $file->disk.':'.$file->directory());

        $upload = StoredUpload::query()
            ->where('reference', 'like', $prefix.'/%')
            ->first();

        // 404 rather than 403 throughout: a file nobody owns and a file owned by
        // someone else must be indistinguishable, or this becomes an oracle.
        abort_if(! $upload instanceof StoredUpload, 404);
        abort_if($request->user()?->cannot('view', $upload) ?? true, 404);

        return $this->stream($file, basename($file->path));
    }

    /**
     * Stream a stored file inline.
     *
     * `nosniff` is not optional here: it stops a browser second-guessing the
     * content type we declare and rendering, say, an image as HTML. A PDF also
     * gets `Content-Security-Policy: sandbox`, see {@see PdfHeaders}.
     */
    private function stream(StoredFile $file, string $filename): StreamedResponse
    {
        $mime = $file->filesystem()->mimeType($file->path);

        return $file->filesystem()->response($file->path, $filename, PdfHeaders::with(is_string($mime) ? $mime : null, [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=300',
        ]));
    }
}
