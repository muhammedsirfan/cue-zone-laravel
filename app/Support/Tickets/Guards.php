<?php

declare(strict_types=1);

namespace App\Support\Tickets;

use App\Models\Approval;
use App\Models\Ticket;
use LogicException;

/** What must already be true before a move. Each returns what is missing, or null. */
final class Guards
{
    public static function check(string $guard, Ticket $ticket): ?string
    {
        // Only work written since the ticket last entered this step counts, so a
        // second trip through repair or testing needs its own entry.
        $thisVisit = ['stage_seq' => $ticket->stage_seq];

        [$passes, $message] = match ($guard) {
            'technician_assigned' => [$ticket->assigned_to !== null, 'Assign the ticket first.'],
            'inspection_recorded' => [$ticket->inspections()->exists(), 'Record the inspection findings first.'],
            'estimate_exists' => [$ticket->estimates()->exists(), 'Add an estimate first.'],
            'estimate_approved' => [self::decision($ticket) === 'approved', "Record the customer's approval first."],
            'estimate_rejected' => [self::decision($ticket) === 'rejected', "Record the customer's refusal first."],
            'repair_recorded' => [$ticket->repairEntries()->where($thisVisit)->exists(), 'Record the repair work first.'],
            'test_passed' => [$ticket->testResults()->where($thisVisit)->first()?->outcome === 'passed', 'Record a passed test first.'],
            'test_failed' => [$ticket->testResults()->where($thisVisit)->first()?->outcome === 'failed', 'Record a failed test first.'],
            default => throw new LogicException("Unknown guard [{$guard}]."),
        };

        return $passes ? null : $message;
    }

    private static function decision(Ticket $ticket): ?string
    {
        $approval = $ticket->currentApproval();

        return $approval instanceof Approval ? $approval->decision : null;
    }
}
