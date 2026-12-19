<?php

declare(strict_types=1);

namespace App\Support\Tickets;

use App\Enums\TicketResolution;
use App\Enums\TicketStatus;
use App\Enums\VendorPermission;
use App\Models\Approval;
use App\Models\Estimate;
use App\Models\Handover;
use App\Models\Inspection;
use App\Models\RepairEntry;
use App\Models\TestResult;
use App\Models\Ticket;
use App\Models\User;
use App\Models\VendorSetting;
use App\Support\Tenancy\VendorAccess;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The stage records. Each is written only on an open ticket that is at the
 * record's step, under the same row lock as a move.
 */
final class TicketRecords
{
    public static function inspect(Ticket $ticket, string $findings, User $user): Inspection
    {
        return self::write($ticket, $user, VendorPermission::InspectionRecord, [TicketStatus::Inspection], function (array $base) use ($ticket, $findings): Inspection {
            $record = $ticket->inspections()->create([...$base, 'findings' => $findings]);
            self::log($ticket, $base, 'inspection', $findings);

            return $record;
        });
    }

    /**
     * Totals are worked out here in whole cents, never taken from the browser.
     *
     * @param  list<array{kind: string, description: string, quantity?: mixed, unit_price: mixed}>  $lines
     */
    public static function estimate(Ticket $ticket, array $lines, ?string $notes, User $user): Estimate
    {
        return self::write($ticket, $user, VendorPermission::EstimateCreate, [TicketStatus::Estimate, TicketStatus::Approval], function (array $base) use ($ticket, $lines, $notes): Estimate {
            $percent = (float) VendorSetting::current()->tax_percent;
            $rows = array_map(function (array $line): array {
                $quantity = blank($line['quantity'] ?? null) ? 1.0 : (float) $line['quantity'];
                $unit = self::cents($line['unit_price']);

                return [
                    'kind' => $line['kind'],
                    'description' => $line['description'],
                    'quantity' => $quantity,
                    'unit_price' => $unit / 100,
                    'line_total' => (int) round($quantity * $unit) / 100,
                ];
            }, $lines);

            $subtotal = array_sum(array_map(fn (array $row): int => self::cents($row['line_total']), $rows));
            $tax = (int) round($subtotal * $percent / 100);

            $estimate = $ticket->estimates()->create([
                ...$base,
                'subtotal' => $subtotal / 100,
                'tax_percent' => $percent,
                'tax_amount' => $tax / 100,
                'total' => ($subtotal + $tax) / 100,
                'notes' => $notes,
            ]);

            foreach ($rows as $row) {
                $estimate->lines()->create([...$base, 'ticket_id' => $ticket->id, ...$row]);
            }

            $ticket->update(['estimated_cost' => ($subtotal + $tax) / 100]);
            self::log($ticket, $base, 'estimate', $notes, ['total' => number_format(($subtotal + $tax) / 100, 2, '.', '')]);

            return $estimate;
        });
    }

    /** A decision is always about the newest estimate. No user means the verified customer. */
    public static function approve(Ticket $ticket, string $decision, string $decidedBy, string $channel, ?string $reason, ?User $user): Approval
    {
        return self::write($ticket, $user, VendorPermission::ApprovalRecord, [TicketStatus::Approval], function (array $base) use ($ticket, $decision, $decidedBy, $channel, $reason): Approval {
            $estimate = $ticket->currentEstimate() ?? throw ValidationException::withMessages(['decision' => 'Add an estimate first.']);

            $record = $ticket->approvals()->create([
                ...$base,
                'estimate_id' => $estimate->id,
                'decision' => $decision,
                'decided_by_name' => $decidedBy,
                'channel' => $channel,
                'reason' => blank($reason) ? null : $reason,
            ]);
            self::log($ticket, $base, $channel === 'tracking_link' ? 'customer_decision' : 'approval', $record->reason, [
                'decision' => $decision,
                'estimated_cost' => (string) $estimate->total,
            ]);

            return $record;
        });
    }

    public static function repair(Ticket $ticket, string $notes, User $user): RepairEntry
    {
        return self::write($ticket, $user, VendorPermission::RepairRecord, [TicketStatus::Repair], function (array $base) use ($ticket, $notes): RepairEntry {
            $record = $ticket->repairEntries()->create([...$base, 'notes' => $notes]);
            self::log($ticket, $base, 'repair', $notes);

            return $record;
        });
    }

    public static function test(Ticket $ticket, string $outcome, ?string $notes, User $user): TestResult
    {
        return self::write($ticket, $user, VendorPermission::TestRecord, [TicketStatus::Testing], function (array $base) use ($ticket, $outcome, $notes): TestResult {
            $record = $ticket->testResults()->create([...$base, 'outcome' => $outcome, 'notes' => $notes]);
            self::log($ticket, $base, 'test', $notes, ['outcome' => $outcome]);

            return $record;
        });
    }

    /** Handing the item back closes the ticket. */
    public static function handover(Ticket $ticket, string $collectedBy, ?string $amount, ?string $notes, User $user): Handover
    {
        $record = self::write($ticket, $user, VendorPermission::HandoverRecord, [TicketStatus::Handover], function (array $base) use ($ticket, $collectedBy, $amount, $notes): Handover {
            $record = $ticket->handovers()->create([...$base, 'collected_by_name' => $collectedBy, 'amount_collected' => blank($amount) ? null : $amount, 'notes' => $notes]);
            $resolution = $ticket->resolution ?? TicketResolution::Repaired;
            $agreed = $resolution === TicketResolution::Repaired ? $ticket->estimated_cost : null;

            $ticket->update([
                'closed_at' => now(),
                'resolution' => $resolution,
                'final_amount' => blank($amount) ? $agreed : $amount,
                'version' => $ticket->version + 1,
            ]);
            self::log($ticket, $base, 'handover', $notes, ['collected_by' => $collectedBy]);

            return $record;
        });

        TicketNotifier::handedOver($ticket, $user);

        return $record;
    }

    /**
     * @template T
     *
     * @param  list<TicketStatus>  $steps
     * @param  Closure(array{stage_seq: int, created_by: ?int}): T  $write
     * @return T
     */
    private static function write(Ticket $ticket, ?User $user, VendorPermission $permission, array $steps, Closure $write): mixed
    {
        if ($user instanceof User) {
            VendorAccess::authorize($user, $permission, $ticket);
        }

        return DB::transaction(function () use ($ticket, $user, $steps, $write): mixed {
            TicketWorkflow::lock($ticket);

            if (! $ticket->isOpen()) {
                throw ValidationException::withMessages(['record' => 'This ticket is closed.']);
            }

            if (! in_array($ticket->status, $steps, true)) {
                throw ValidationException::withMessages(['record' => "That cannot be recorded at the {$ticket->status->label()} step."]);
            }

            return $write(['stage_seq' => $ticket->stage_seq, 'created_by' => $user?->id]);
        });
    }

    /**
     * @param  array{stage_seq: int, created_by: ?int}  $base
     * @param  array<string, mixed>|null  $data
     */
    private static function log(Ticket $ticket, array $base, string $type, ?string $note, ?array $data = null): void
    {
        $ticket->events()->create(['user_id' => $base['created_by'], 'type' => $type, 'note' => $note, 'data' => $data]);
    }

    private static function cents(mixed $amount): int
    {
        return (int) round((float) $amount * 100);
    }
}
