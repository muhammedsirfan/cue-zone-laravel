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
 * @property string $collected_by_name
 * @property ?string $amount_collected
 * @property ?string $notes
 * @property ?\Carbon\CarbonInterface $created_at
 * @property-read ?User $author
 */
#[Fillable(['ticket_id', 'stage_seq', 'created_by', 'collected_by_name', 'amount_collected', 'notes'])]
final class Handover extends Model
{
    use IsStageRecord;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['amount_collected' => 'decimal:2'];
    }
}
