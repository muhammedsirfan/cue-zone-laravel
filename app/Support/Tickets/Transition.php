<?php

declare(strict_types=1);

namespace App\Support\Tickets;

use App\Enums\TicketResolution;
use App\Enums\TicketStatus;
use App\Enums\VendorPermission;

final readonly class Transition
{
    /**
     * @param  list<string>  $guards  keys of {@see Guards::check()}
     * @param  'forward'|'back'|'cancel'|'reopen'  $kind
     */
    public function __construct(
        public TicketStatus $from,
        public TicketStatus $to,
        public string $label,
        public VendorPermission $permission,
        public array $guards = [],
        public string $kind = 'forward',
        public bool $needsReason = false,
        public ?TicketResolution $resolution = null,
        public bool $whileOnHold = false,
    ) {}
}
