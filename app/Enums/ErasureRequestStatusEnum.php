<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Where a customer's request to be erased stands.
 */
enum ErasureRequestStatusEnum: string
{
    case Pending = 'pending';
    case Done = 'done';
}
