<?php

declare(strict_types=1);

namespace Tests\Fixtures\Models;

use App\Traits\HasUuid;
use App\Traits\Reorderable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;

/**
 * A consumer of {@see Reorderable} with no fillable list, sharing the fixture
 * table with {@see OrderedItem}. Spatie's Role is the real-world shape: fully
 * unguarded, so a trait that appends to `$fillable` silently guards it.
 *
 * @property int $position
 * @property string $uuid
 * @property string $name
 */
#[Table(name: 'ordered_items')]
#[Unguarded]
final class UnguardedItem extends Model
{
    use HasUuid, Reorderable;
}
