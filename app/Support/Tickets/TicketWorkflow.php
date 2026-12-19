<?php

declare(strict_types=1);

namespace App\Support\Tickets;

use App\Enums\HoldReason;
use App\Enums\TicketStatus;
use App\Enums\VendorPermission;
use App\Models\CallbackRequest;
use App\Models\Ticket;
use App\Models\User;
use App\Support\Tenancy\VendorAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Every change of a ticket's step, hold, resolution or closed state goes through
 * here, under a row lock, with its timeline entry in the same transaction.
 */
final class TicketWorkflow
{
    /**
     * The moves this user may make from where the ticket is, each with what still
     * blocks it.
     *
     * @return list<array{to: TicketStatus, label: string, needs_reason: bool, blocked_by: list<string>}>
     */
    public static function availableFor(Ticket $ticket, User $user): array
    {
        $moves = [];

        foreach (Workflow::transitions() as $transition) {
            if ($transition->from !== $ticket->status || ! self::mayMake($transition, $ticket, $user)) {
                continue;
            }

            // A closed ticket can only be reopened, and only a closed one can be.
            if (($transition->kind === 'reopen') === $ticket->isOpen()) {
                continue;
            }

            $blocked = array_values(array_filter(array_map(fn (string $guard): ?string => Guards::check($guard, $ticket), $transition->guards)));

            if ($ticket->on_hold && ! $transition->whileOnHold) {
                $blocked[] = 'Release the hold first.';
            }

            $moves[] = ['to' => $transition->to, 'label' => $transition->label, 'needs_reason' => $transition->needsReason, 'blocked_by' => $blocked];
        }

        return $moves;
    }

    /**
     * @param  array{note?: ?string, version?: int|string|null, idempotency_key?: ?string}  $data
     */
    public static function move(Ticket $ticket, TicketStatus $to, User $user, array $data = []): Ticket
    {
        VendorAccess::authorize($user, VendorPermission::TicketsView, $ticket);
        $note = blank($data['note'] ?? null) ? null : $data['note'];
        $key = $data['idempotency_key'] ?? null;
        $version = isset($data['version']) ? (int) $data['version'] : null;

        [$from, $replayed] = DB::transaction(function () use ($ticket, $to, $user, $note, $key, $version): array {
            self::lock($ticket);

            // A retried request gets the first result back and writes nothing.
            if ($key !== null && $ticket->events()->where('idempotency_key', $key)->exists()) {
                return [$ticket->status, true];
            }

            self::refuseStale($ticket, $version);

            $from = $ticket->status;
            $transition = Workflow::find($from, $to) ?? self::fail('status', "A ticket cannot move from {$from->label()} to {$to->label()}.");

            abort_unless(self::mayMake($transition, $ticket, $user), 403);

            if ($transition->kind === 'reopen') {
                if ($ticket->isOpen()) {
                    self::fail('status', 'This ticket is not closed.');
                }

                if ($ticket->device->openTicket() instanceof Ticket) {
                    self::fail('status', 'This device already has another open ticket. Close that one first.');
                }
            } elseif (! $ticket->isOpen()) {
                self::fail('status', 'This ticket is closed. Reopen it first.');
            }

            if ($ticket->on_hold && ! $transition->whileOnHold) {
                self::fail('status', 'Release the hold first.');
            }

            if ($transition->needsReason && $note === null) {
                self::fail('note', 'Give a reason.');
            }

            foreach ($transition->guards as $guard) {
                $missing = Guards::check($guard, $ticket);

                if ($missing !== null) {
                    self::fail('status', $missing);
                }
            }

            $ticket->update([
                'status' => $to,
                'stage_seq' => $ticket->stage_seq + 1,
                'version' => $ticket->version + 1,
                'resolution' => $transition->kind === 'reopen' ? null : ($transition->resolution ?? $ticket->resolution),
                'closed_at' => $to === TicketStatus::Cancelled ? now() : null,
                ...self::noHold(),
            ]);
            $ticket->events()->create([
                'user_id' => $user->id,
                'type' => $transition->kind === 'reopen' ? 'reopened' : 'status',
                'from_status' => $from->value,
                'to_status' => $to->value,
                'note' => $note,
                'idempotency_key' => $key,
            ]);

            return [$from, false];
        });

        if (! $replayed) {
            TicketNotifier::statusChanged($ticket, $from, $to, $user, $note);
        }

        return $ticket;
    }

    public static function hold(Ticket $ticket, HoldReason $reason, ?string $note, User $user, ?int $version = null): void
    {
        VendorAccess::authorize($user, VendorPermission::TicketsUpdate, $ticket);

        DB::transaction(function () use ($ticket, $reason, $note, $user, $version): void {
            self::lock($ticket);
            self::refuseStale($ticket, $version);

            if (! $ticket->isOpen() || $ticket->on_hold || ! $ticket->status->allowsHold()) {
                self::fail('reason', 'This ticket cannot be put on hold now.');
            }

            $ticket->update(['on_hold' => true, 'hold_reason' => $reason, 'hold_note' => $note, 'hold_since' => now(), 'version' => $ticket->version + 1]);
            $ticket->events()->create(['user_id' => $user->id, 'type' => 'hold', 'note' => $note, 'data' => ['reason' => $reason->value]]);
        });
    }

    public static function release(Ticket $ticket, User $user, ?int $version = null): void
    {
        VendorAccess::authorize($user, VendorPermission::TicketsUpdate, $ticket);

        DB::transaction(function () use ($ticket, $user, $version): void {
            self::lock($ticket);
            self::refuseStale($ticket, $version);

            if (! $ticket->on_hold) {
                self::fail('reason', 'This ticket is not on hold.');
            }

            $ticket->update([...self::noHold(), 'version' => $ticket->version + 1]);
            $ticket->events()->create(['user_id' => $user->id, 'type' => 'release']);
        });
    }

    public static function assign(Ticket $ticket, ?User $assignee, User $user): void
    {
        VendorAccess::authorize($user, VendorPermission::TicketsAssign, $ticket);

        if ($assignee instanceof User && $assignee->vendor_id !== $ticket->vendor_id) {
            self::fail('assigned_to', 'Pick someone from this shop.');
        }

        $changed = $ticket->assigned_to !== $assignee?->id;
        $ticket->update(['assigned_to' => $assignee?->id]);
        $ticket->events()->create([
            'user_id' => $user->id,
            'type' => 'assigned',
            'note' => $assignee instanceof User ? "Assigned to {$assignee->name}" : 'Unassigned',
        ]);

        if ($changed && $assignee instanceof User) {
            TicketNotifier::assigned($ticket, $assignee, $user);
        }
    }

    public static function note(Ticket $ticket, string $note, User $user, bool $public = false): void
    {
        VendorAccess::authorize($user, VendorPermission::TicketsUpdate, $ticket);

        $ticket->events()->create(['user_id' => $user->id, 'type' => 'note', 'note' => $note, 'is_public' => $public]);
    }

    /**
     * One open request per ticket: asking twice while staff have not rung back
     * yet returns the request already waiting.
     */
    public static function requestCallback(Ticket $ticket, ?string $note, string $source = 'status_page'): CallbackRequest
    {
        $open = $ticket->callbacks()->open()->first();

        if ($open instanceof CallbackRequest) {
            return $open;
        }

        $callback = DB::transaction(function () use ($ticket, $note, $source): CallbackRequest {
            $callback = $ticket->callbacks()->create(['source' => $source, 'note' => blank($note) ? null : $note]);
            $ticket->events()->create(['type' => 'callback_requested', 'note' => $callback->note, 'data' => ['source' => $source]]);

            return $callback;
        });

        TicketNotifier::customerActed(
            $ticket,
            "Call back requested on {$ticket->number}",
            'The customer asked to be called back.'.($callback->note === null ? '' : " Message: {$callback->note}"),
        );

        return $callback;
    }

    public static function handleCallback(CallbackRequest $callback, User $user, ?string $note): void
    {
        VendorAccess::authorize($user, VendorPermission::TicketsUpdate, $callback->ticket);

        if (! $callback->isOpen()) {
            return;
        }

        DB::transaction(function () use ($callback, $user, $note): void {
            $callback->update(['handled_at' => now(), 'handled_by' => $user->id]);
            $callback->ticket->events()->create(['user_id' => $user->id, 'type' => 'callback_done', 'note' => blank($note) ? null : $note]);
        });
    }

    /** Refreshes the ticket under `SELECT … FOR UPDATE`, so two taps cannot both pass. */
    public static function lock(Ticket $ticket): void
    {
        $fresh = Ticket::query()->lockForUpdate()->findOrFail($ticket->id);
        $ticket->setRawAttributes($fresh->getAttributes(), true);
    }

    public static function refuseStale(Ticket $ticket, ?int $version): void
    {
        if ($version !== null && $version !== $ticket->version) {
            self::fail('status', 'Someone else changed this ticket. Reload the page and try again.');
        }
    }

    private static function mayMake(Transition $transition, Ticket $ticket, User $user): bool
    {
        return VendorAccess::allows($user, $transition->permission, $ticket);
    }

    /**
     * @return array<string, mixed>
     */
    private static function noHold(): array
    {
        return ['on_hold' => false, 'hold_reason' => null, 'hold_note' => null, 'hold_since' => null];
    }

    private static function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
