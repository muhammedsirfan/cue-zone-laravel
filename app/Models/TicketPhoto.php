<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PhotoKind;
use App\Traits\BelongsToVendor;
use App\Traits\HasUuid;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $uuid
 * @property int $vendor_id
 * @property int $ticket_id
 * @property PhotoKind $kind
 * @property string $path
 * @property ?int $created_by
 * @property ?CarbonInterface $created_at
 * @property ?CarbonInterface $removed_at
 * @property ?int $removed_by
 */
#[Fillable(['ticket_id', 'kind', 'path', 'created_by', 'removed_at', 'removed_by'])]
final class TicketPhoto extends Model
{
    use BelongsToVendor, HasUuid;

    public const null UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['kind' => PhotoKind::class, 'removed_at' => 'datetime'];
    }
}
