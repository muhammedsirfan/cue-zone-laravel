<?php

declare(strict_types=1);

namespace App\Enums;

enum ExportStatus: string
{
    case Queued = 'queued';
    case Running = 'running';
    case Ready = 'ready';
    case Failed = 'failed';

    public function isOpen(): bool
    {
        return $this === self::Queued || $this === self::Running;
    }
}
