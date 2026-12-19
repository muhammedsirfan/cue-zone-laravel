<?php

declare(strict_types=1);

namespace Tests\Fixtures\Models;

use App\Traits\HasUuid;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

/**
 * A Sanctum tokenable that is neither a staff `User` nor a `Customer`, standing
 * in for any identity a project adds later.
 *
 * @property string $uuid
 * @property string $name
 */
#[Fillable(['name'])]
#[Table(name: 'ordered_items')]
final class ServiceAccount extends Authenticatable
{
    use HasApiTokens, HasUuid;
}
