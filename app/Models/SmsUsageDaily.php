<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Read-only view of one `sms_usage_daily` counter row.
 *
 * {@see \App\Support\Sms\SmsUsage} is the only writer. Not Auditable and not
 * personal data: counts only.
 *
 * @property CarbonImmutable $date
 *
 * @mixin IdeHelperSmsUsageDaily
 */
#[Guarded(['*'])]
#[Table(name: 'sms_usage_daily')]
final class SmsUsageDaily extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date' => 'date',
            'messages' => 'integer',
            'segments' => 'integer',
        ];
    }
}
