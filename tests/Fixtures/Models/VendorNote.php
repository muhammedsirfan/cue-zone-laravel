<?php

declare(strict_types=1);

namespace Tests\Fixtures\Models;

use App\Traits\BelongsToVendor;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $vendor_id
 * @property string $body
 */
#[Fillable(['body'])]
#[Table(name: 'vendor_notes')]
final class VendorNote extends Model
{
    use BelongsToVendor;
}
