<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * What a vendor's own job role (Receptionist, Technician, Manager…) may do.
 * Stored per role as `permission => scope`. The Vendor Admin always has All.
 */
enum VendorPermission: string
{
    case TicketsView = 'tickets.view';
    case TicketsCreate = 'tickets.create';
    case TicketsUpdate = 'tickets.update';
    case TicketsAssign = 'tickets.assign';
    case Customers = 'customers';
    case InspectionRecord = 'inspection.record';
    case EstimateCreate = 'estimate.create';
    case ApprovalRecord = 'approval.record';
    case RepairRecord = 'repair.record';
    case TestRecord = 'test.record';
    case HandoverRecord = 'handover.record';
    case Bookings = 'booking.manage';
    case InvoiceIssue = 'invoice.issue';
    case InvoiceCancel = 'invoice.cancel';
    case TicketsReopen = 'tickets.reopen';

    /**
     * @return list<array{key: string, label: string, scopes: list<array{label: string, value: string}>}>
     */
    public static function matrix(): array
    {
        return array_map(fn (self $permission): array => [
            'key' => $permission->value,
            'label' => $permission->label(),
            'scopes' => array_map(fn (AccessScope $scope): array => ['label' => $scope->label(), 'value' => $scope->value], $permission->scopes()),
        ], self::cases());
    }

    public function label(): string
    {
        return match ($this) {
            self::TicketsView => 'View tickets',
            self::TicketsCreate => 'Raise tickets',
            self::TicketsUpdate => 'Work on tickets (change status, add notes)',
            self::TicketsAssign => 'Assign tickets to staff',
            self::Customers => 'Customers and devices',
            self::InspectionRecord => 'Record inspections',
            self::EstimateCreate => 'Make estimates',
            self::ApprovalRecord => "Record the customer's decision",
            self::RepairRecord => 'Record repair work',
            self::TestRecord => 'Record test results',
            self::HandoverRecord => 'Record the handover',
            self::Bookings => 'Manage bookings',
            self::InvoiceIssue => 'Issue customer invoices',
            self::InvoiceCancel => 'Cancel customer invoices',
            self::TicketsReopen => 'Reopen closed tickets',
        };
    }

    /**
     * @return list<AccessScope>
     */
    public function scopes(): array
    {
        return match ($this) {
            self::TicketsView, self::TicketsUpdate, self::InspectionRecord, self::EstimateCreate,
            self::RepairRecord, self::TestRecord => AccessScope::cases(),
            default => [AccessScope::None, AccessScope::All],
        };
    }
}
