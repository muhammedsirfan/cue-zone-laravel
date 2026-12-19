<?php

declare(strict_types=1);

namespace App\Support\Tickets;

use App\Enums\TicketResolution;
use App\Enums\TicketStatus;
use App\Enums\VendorPermission;

/**
 * The only moves a ticket can make (SRS FR-TK-7). Every shop shares them; who
 * may make one comes from the permission it names, held through a vendor role.
 */
final class Workflow
{
    /**
     * @return list<Transition>
     */
    public static function transitions(): array
    {
        $desk = VendorPermission::TicketsCreate;
        $manager = VendorPermission::TicketsAssign;
        $approval = VendorPermission::ApprovalRecord;
        $test = VendorPermission::TestRecord;
        [$intake, $inspection, $estimate, $approvalStep, $repair, $testing, $handover, $cancelled] = TicketStatus::cases();

        $transitions = [
            new Transition($intake, $inspection, 'Start inspection', $desk, ['technician_assigned']),
            new Transition($inspection, $estimate, 'Inspection done', VendorPermission::InspectionRecord, ['inspection_recorded']),
            new Transition($estimate, $approvalStep, 'Send for approval', VendorPermission::TicketsUpdate, ['estimate_exists']),
            new Transition($approvalStep, $repair, 'Approved: start repair', $approval, ['estimate_approved']),
            new Transition($approvalStep, $handover, 'Rejected: return item', $approval, ['estimate_rejected'], resolution: TicketResolution::ReturnedUnrepaired),
            new Transition($repair, $testing, 'Repair done', VendorPermission::RepairRecord, ['repair_recorded']),
            new Transition($testing, $repair, 'Test failed: back to repair', $test, ['test_failed'], kind: 'back'),
            new Transition($testing, $handover, 'Test passed', $test, ['test_passed'], resolution: TicketResolution::Repaired),
        ];

        foreach ([$intake, $inspection, $estimate, $approvalStep, $repair, $testing] as $from) {
            $transitions[] = new Transition(
                $from, $cancelled, 'Cancel ticket', in_array($from, [$repair, $testing], true) ? $manager : $desk,
                kind: 'cancel', needsReason: true, resolution: TicketResolution::Cancelled, whileOnHold: true,
            );
        }

        foreach ([[$handover, $inspection], [$cancelled, $intake]] as [$from, $to]) {
            $transitions[] = new Transition($from, $to, 'Reopen', VendorPermission::TicketsReopen, kind: 'reopen', needsReason: true);
        }

        return $transitions;
    }

    public static function find(TicketStatus $from, TicketStatus $to): ?Transition
    {
        return array_find(self::transitions(), fn (Transition $t): bool => $t->from === $from && $t->to === $to);
    }
}
