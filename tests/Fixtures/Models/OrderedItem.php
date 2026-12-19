<?php

declare(strict_types=1);

namespace Tests\Fixtures\Models;

use App\Traits\HasUuid;
use App\Traits\Reorderable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * The smallest model that carries {@see Reorderable}, so the foundation can
 * test the trait without the demo's Product, which `foundation:init` deletes.
 *
 * @property int $position
 * @property string $uuid
 * @property string $name
 */
#[Fillable(['name', 'position'])]
#[Table(name: 'ordered_items')]
final class OrderedItem extends Model
{
    use HasUuid, Reorderable, SoftDeletes;
}
