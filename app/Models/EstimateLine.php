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
 * @property string $kind
 * @property string $description
 * @property string $quantity
 * @property string $unit_price
 * @property string $line_total
 * @property ?\Carbon\CarbonInterface $created_at
 * @property-read ?User $author
 */
#[Fillable(['ticket_id', 'stage_seq', 'created_by', 'estimate_id', 'kind', 'description', 'quantity', 'unit_price', 'line_total'])]
final class EstimateLine extends Model
{
    use IsStageRecord;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['quantity' => 'decimal:2', 'unit_price' => 'decimal:2', 'line_total' => 'decimal:2'];
    }
}
