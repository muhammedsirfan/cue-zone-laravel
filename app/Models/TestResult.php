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
 * @property string $outcome
 * @property ?string $notes
 * @property ?\Carbon\CarbonInterface $created_at
 * @property-read ?User $author
 */
#[Fillable(['ticket_id', 'stage_seq', 'created_by', 'outcome', 'notes'])]
final class TestResult extends Model
{
    use IsStageRecord;
}
