<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\BelongsToVendor;
use Illuminate\Database\Eloquent\Model;

final class AgentApiKey extends Model
{
    use BelongsToVendor;

    protected $hidden = ['digest'];
}
