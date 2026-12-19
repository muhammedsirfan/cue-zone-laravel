<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Models\User;
use App\Support\Audit\SecurityAudit;
use Lab404\Impersonate\Events\LeaveImpersonation;
use Lab404\Impersonate\Events\TakeImpersonation;

/**
 * Audits the start and end of every impersonation session.
 *
 * Without this, an impersonator leaves no trace: the session swap is not a model
 * change, so nothing is recorded, and every action taken while impersonating
 * would look like the target's own work.
 */
final class LogImpersonation
{
    public function handleTake(TakeImpersonation $event): void
    {
        $this->record('impersonation.started', $event->impersonator, $event->impersonated);
    }

    public function handleLeave(LeaveImpersonation $event): void
    {
        $this->record('impersonation.stopped', $event->impersonator, $event->impersonated);
    }

    private function record(string $event, mixed $impersonator, mixed $impersonated): void
    {
        if (! $impersonator instanceof User || ! $impersonated instanceof User) {
            return;
        }

        // The audit hangs off the impersonated account — the one whose activity
        // a reviewer would be looking at — with the impersonator as the causer.
        SecurityAudit::record($event, $impersonated, [
            'impersonator_id' => $impersonator->getKey(),
            'impersonator_name' => $impersonator->name,
            'impersonated_id' => $impersonated->getKey(),
            'impersonated_name' => $impersonated->name,
        ], $impersonator);
    }
}
