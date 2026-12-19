<?php

declare(strict_types=1);

namespace App\Support\Tickets;

use App\Enums\PhotoKind;
use App\Enums\VendorPermission;
use App\Helpers\FileHelper;
use App\Models\Ticket;
use App\Models\TicketPhoto;
use App\Models\User;
use App\Support\Tenancy\VendorAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Adding and removing a ticket's photos. */
final class TicketPhotos
{
    public const int LIMIT = 20;

    /**
     * @param  list<string>  $tokens  staged uploads of the `ticket_photo` type
     */
    public static function add(Ticket $ticket, PhotoKind $kind, array $tokens, User $user): void
    {
        VendorAccess::authorize($user, VendorPermission::TicketsUpdate, $ticket);

        DB::transaction(function () use ($ticket, $kind, $tokens, $user): void {
            TicketWorkflow::lock($ticket);

            if (! $ticket->isOpen()) {
                self::fail('This ticket is closed.');
            }

            if ($ticket->photos()->count() + count($tokens) > self::LIMIT) {
                self::fail('A ticket holds at most '.self::LIMIT.' photos.');
            }

            foreach ($tokens as $token) {
                $path = FileHelper::promoteToPrivate($token, 'ticket_photo', $user->id);

                if ($path === null) {
                    self::fail('That upload has expired. Add the photo again.');
                }

                $ticket->photos()->create(['kind' => $kind, 'path' => $path, 'created_by' => $user->id]);
            }

            $ticket->events()->create(['user_id' => $user->id, 'type' => 'photos', 'note' => count($tokens).' '.$kind->value.' photo(s) added']);
        });
    }

    /** Taking a photo down is a desk decision, so it needs more than working on the ticket. */
    public static function remove(Ticket $ticket, TicketPhoto $photo, User $user): void
    {
        VendorAccess::authorize($user, VendorPermission::TicketsCreate, $ticket);
        abort_unless($photo->ticket_id === $ticket->id && $photo->removed_at === null, 404);

        DB::transaction(function () use ($ticket, $photo, $user): void {
            $photo->update(['removed_at' => now(), 'removed_by' => $user->id]);
            $ticket->events()->create(['user_id' => $user->id, 'type' => 'photo_removed', 'note' => $photo->kind->label()]);
        });
    }

    private static function fail(string $message): never
    {
        throw ValidationException::withMessages(['photos' => $message]);
    }
}
