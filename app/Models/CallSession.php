<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\BelongsToVendor;
use App\Traits\HasUuid;
use Illuminate\Database\Eloquent\Model;

final class CallSession extends Model
{
    use BelongsToVendor, HasUuid;
}
