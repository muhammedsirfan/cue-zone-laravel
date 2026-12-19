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
 * @property string $subtotal
 * @property string $tax_percent
 * @property string $tax_amount
 * @property string $total
 * @property ?string $notes
 * @property ?\Carbon\CarbonInterface $created_at
 * @property-read ?User $author
 */
#[Fillable(['ticket_id', 'stage_seq', 'created_by', 'subtotal', 'tax_percent', 'tax_amount', 'total', 'notes'])]
final class Estimate extends Model
{
    use IsStageRecord;

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<EstimateLine, $this>
     */
    public function lines(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(EstimateLine::class)->orderBy('id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['subtotal' => 'decimal:2', 'tax_percent' => 'decimal:2', 'tax_amount' => 'decimal:2', 'total' => 'decimal:2'];
    }
}
