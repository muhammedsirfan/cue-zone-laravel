<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\BelongsToVendor;
use Illuminate\Database\Eloquent\Model;

final class TicketMessage extends Model
{
    use BelongsToVendor;
}
