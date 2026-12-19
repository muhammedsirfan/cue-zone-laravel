<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\IsStageRecord;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $vendor_id
 * @property int $ticket_id
 * @property int $stage_seq
 * @property ?int $created_by
 * @property int $estimate_id
 * @property string $decision
 * @property string $decided_by_name
 * @property string $channel
 * @property ?string $reason
 * @property ?\Carbon\CarbonInterface $created_at
 * @property-read ?User $author
 */
#[Fillable(['ticket_id', 'stage_seq', 'created_by', 'estimate_id', 'decision', 'decided_by_name', 'channel', 'reason'])]
final class Approval extends Model
{
    use IsStageRecord;
}
