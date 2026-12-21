<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\Vendor;
use App\Support\Tenancy\VendorContext;
use App\Support\Tickets\Workflow;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('tickets:check-workflows')]
#[Description('Report invalid stages, transitions, missing items and inconsistent closures without changing tickets')]
final class CheckTicketWorkflows extends Command
{
    public function handle(VendorContext $context): int
    {
        $issues = 0;
        foreach (Vendor::query()->lazyById() as $vendor) {
            $context->run($vendor, function () use ($vendor, &$issues): void {
                foreach (Ticket::query()->withCount('items')->with('events')->lazyById(100) as $ticket) {
                    $stage = TicketStatus::tryFrom((string) $ticket->getRawOriginal('status'));
                    $errors = [];
                    if (! $stage) {
                        $errors[] = 'unknown stage';
                    }
                    if ($ticket->items_count < 1 || $ticket->items_count > 10) {
                        $errors[] = 'invalid item count';
                    }
                    if ($ticket->closed_at && ! in_array($stage, [TicketStatus::Handover, TicketStatus::Cancelled], true)) {
                        $errors[] = 'unexpected closed stage';
                    }
                    foreach ($ticket->events as $event) {
                        if ($event->from_status === null || $event->to_status === null) {
                            continue;
                        }
                        $from = TicketStatus::tryFrom($event->from_status);
                        $to = TicketStatus::tryFrom($event->to_status);
                        if (! $from || ! $to || ! Workflow::find($from, $to)) {
                            $errors[] = 'invalid transition #'.$event->id;
                        }
                    }
                    if ($errors) {
                        $this->error($vendor->uuid.' / '.$ticket->number.' '.implode(', ', $errors));
                        $issues++;
                    }
                }
            });
        }
        $this->info("Tickets requiring review: {$issues}");

        return $issues ? self::FAILURE : self::SUCCESS;
    }
}
