<?php

declare(strict_types=1);

namespace App\Support\Tickets;

use App\Enums\TicketStatus;
use App\Enums\VendorPermission;
use App\Models\CallbackRequest;
use App\Models\Ticket;
use App\Models\User;
use App\Support\Tenancy\VendorAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Every status change goes through here: it checks the user may work on the
 * ticket, that the step's required details are present, and writes the timeline.
 * The statuses are the same for every role and any of them can be picked, so a
 * wrong move is fixed by moving it back; the timeline is the record of both.
 */
final class TicketWorkflow
{
    /**
     * Statuses this user may move the ticket to now: every other status, or none.
     *
     * @return list<TicketStatus>
     */
    public static function nextFor(Ticket $ticket, User $user): array
    {
        if (! VendorAccess::allows($user, VendorPermission::TicketsUpdate, $ticket)) {
            return [];
        }

        return array_values(array_filter(TicketStatus::cases(), fn (TicketStatus $status): bool => $status !== $ticket->status));
    }

    /**
     * @param  array{note?: ?string, diagnosis?: ?string, estimated_cost?: mixed, final_amount?: mixed, expected_delivery_on?: ?string}  $data
     */
    public static function move(Ticket $ticket, TicketStatus $to, User $user, array $data = []): Ticket
    {
        VendorAccess::authorize($user, VendorPermission::TicketsUpdate, $ticket);

        if ($to === $ticket->status) {
            throw ValidationException::withMessages(['status' => "The ticket is already {$to->label()}. Pick the status to move it to."]);
        }

        self::requireDetails($ticket, $to, $data);
        $from = $ticket->status;

        DB::transaction(function () use ($ticket, $to, $user, $data): void {
            $from = $ticket->status;
            $previousDecision = $ticket->decision;
            $changes = [
                'status' => $to,
                'held_from' => $to === TicketStatus::OnHold ? ($from === TicketStatus::OnHold ? $ticket->held_from : $from) : null,
                'closed_at' => $to->isClosed() ? now() : null,
            ];

            if ($to === TicketStatus::Diagnosed) {
                $changes['diagnosis'] = $data['diagnosis'];
                $changes['estimated_cost'] = $data['estimated_cost'];
            }

            $changes['decision'] = match (true) {
                $from === TicketStatus::Diagnosed && $to === TicketStatus::InRepair => 'approved',
                $from === TicketStatus::Diagnosed && $to === TicketStatus::Cancelled => 'rejected',
                in_array($to, [TicketStatus::Received, TicketStatus::Diagnosed], true) => null,
                default => $ticket->decision,
            };

            if ($to === TicketStatus::Ready) {
                $changes['final_amount'] = $data['final_amount'];
            }

            if (! empty($data['expected_delivery_on'])) {
                $changes['expected_delivery_on'] = $data['expected_delivery_on'];
            }

            $ticket->update($changes);
            $ticket->events()->create([
                'user_id' => $user->id,
                'type' => $from->isClosed() ? 'reopened' : 'status',
                'from_status' => $from->value,
                'to_status' => $to->value,
                'note' => blank($data['note'] ?? null) ? null : $data['note'],
                'data' => array_filter([
                    'diagnosis' => $to === TicketStatus::Diagnosed ? $changes['diagnosis'] : null,
                    'estimated_cost' => $to === TicketStatus::Diagnosed ? $changes['estimated_cost'] : null,
                    'decision' => $changes['decision'] !== $previousDecision ? $changes['decision'] : null,
                    'final_amount' => $to === TicketStatus::Ready ? $changes['final_amount'] : null,
                ], fn (mixed $value): bool => $value !== null) ?: null,
            ]);
        });

        TicketNotifier::statusChanged($ticket, $from, $to, $user, blank($data['note'] ?? null) ? null : $data['note']);

        return $ticket;
    }

    public static function assign(Ticket $ticket, ?User $assignee, User $user): void
    {
        VendorAccess::authorize($user, VendorPermission::TicketsAssign, $ticket);

        if ($assignee instanceof User && $assignee->vendor_id !== $ticket->vendor_id) {
            throw ValidationException::withMessages(['assigned_to' => 'Pick someone from this shop.']);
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
     * The customer answers the estimate from the status page (SRS FR-TK-9). It
     * records the decision only; staff still move the ticket, so a tap never
     * starts paid work on its own.
     */
    public static function customerDecision(Ticket $ticket, bool $approved, ?string $reason): void
    {
        if (! $ticket->awaitsCustomerDecision()) {
            throw ValidationException::withMessages(['decision' => trans('tickets.status_page.decision_closed')]);
        }

        $decision = $approved ? 'approved' : 'rejected';

        DB::transaction(function () use ($ticket, $decision, $reason): void {
            $ticket->update(['decision' => $decision]);
            $ticket->events()->create([
                'type' => 'customer_decision',
                'note' => blank($reason) ? null : $reason,
                'data' => ['decision' => $decision, 'estimated_cost' => $ticket->estimated_cost],
            ]);
        });

        TicketNotifier::customerActed(
            $ticket,
            $approved ? "Customer approved the estimate on {$ticket->number}" : "Customer declined the estimate on {$ticket->number}",
            $approved
                ? "The customer approved {$ticket->estimated_cost} on the status page. Move the ticket to In repair when work starts."
                : 'The customer declined the estimate on the status page.'.(blank($reason) ? '' : " Reason: {$reason}"),
        );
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

    /**
     * @param  array<string, mixed>  $data
     */
    private static function requireDetails(Ticket $ticket, TicketStatus $to, array $data): void
    {
        $from = $ticket->status;

        $missing = array_filter([
            'diagnosis' => $to === TicketStatus::Diagnosed && blank($data['diagnosis'] ?? null) ? 'Record the diagnosis.' : null,
            'estimated_cost' => $to === TicketStatus::Diagnosed && ! is_numeric($data['estimated_cost'] ?? null) ? 'Enter the estimated cost.' : null,
            'final_amount' => $to === TicketStatus::Ready && ! is_numeric($data['final_amount'] ?? null) ? 'Enter the final amount.' : null,
            'note' => match (true) {
                filled($data['note'] ?? null) => null,
                in_array($to, [TicketStatus::OnHold, TicketStatus::Cancelled], true) => 'Give a reason.',
                $from->isCorrectionTo($to) => 'Say why the ticket is moving back.',
                default => null,
            },
        ]);

        if ($from->isClosed() && ! $to->isClosed() && $ticket->device->openTicket() instanceof Ticket) {
            $missing['status'] = 'This device already has another open ticket. Close that one first.';
        }

        if ($missing !== []) {
            throw ValidationException::withMessages($missing);
        }
    }
}
