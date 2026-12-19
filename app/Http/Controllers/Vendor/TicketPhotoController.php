<?php

declare(strict_types=1);

namespace App\Http\Controllers\Vendor;

use App\Enums\PhotoKind;
use App\Enums\VendorPermission;
use App\Helpers\Toast;
use App\Http\Controllers\Controller;
use App\Models\Ticket;
use App\Models\TicketPhoto;
use App\Support\Tenancy\VendorAccess;
use App\Support\Tickets\TicketPhotos;
use App\Support\Uploads\StoredFile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Photos are served from here rather than the signed `files.show` route: that
 * one lets only the uploader in, and everyone who may see the ticket must.
 */
final class TicketPhotoController extends Controller
{
    public function store(Request $request, Ticket $ticket): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::enum(PhotoKind::class)],
            'photos' => ['required', 'array', 'min:1', 'max:'.TicketPhotos::LIMIT],
            'photos.*' => ['required', 'uuid', 'distinct'],
        ]);

        TicketPhotos::add($ticket, PhotoKind::from($data['kind']), array_values($data['photos']), $request->user());
        Toast::success('Photos added.');

        return back();
    }

    public function show(Request $request, Ticket $ticket, TicketPhoto $photo): StreamedResponse
    {
        VendorAccess::authorize($request->user(), VendorPermission::TicketsView, $ticket);
        abort_unless($photo->ticket_id === $ticket->id && $photo->removed_at === null, 404);

        $file = StoredFile::parse($photo->path);
        abort_if(! $file instanceof StoredFile || ! $file->exists(), 404);

        return $file->filesystem()->response($file->path, basename($file->path), [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=300',
        ]);
    }

    public function destroy(Request $request, Ticket $ticket, TicketPhoto $photo): RedirectResponse
    {
        TicketPhotos::remove($ticket, $photo, $request->user());
        Toast::success('Photo removed.');

        return back();
    }
}
