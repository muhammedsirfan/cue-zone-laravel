<?php

declare(strict_types=1);

namespace App\Support\Tickets;

use App\Models\Ticket;
use App\Models\User;

final class SaveTicketRecord
{
    public static function handle(Ticket $ticket, string $type, array $data, User $user): void
    {
        match ($type) {
            'inspection' => TicketRecords::inspect($ticket, $data['findings'], $user),
            'estimate' => TicketRecords::estimate($ticket, array_values($data['lines']), $data['notes'] ?? null, $user),
            'approval' => TicketRecords::approve($ticket, $data['decision'], $data['decided_by_name'], $data['channel'], $data['reason'] ?? null, $user),
            'repair' => TicketRecords::repair($ticket, $data['notes'], $user),
            'test' => TicketRecords::test($ticket, $data['outcome'], $data['notes'] ?? null, $user),
            'handover' => TicketRecords::handover($ticket, $data['collected_by_name'], isset($data['amount_collected']) ? (string) $data['amount_collected'] : null, $data['notes'] ?? null, $user),
        };
    }
}
