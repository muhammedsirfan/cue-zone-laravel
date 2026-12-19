<?php

declare(strict_types=1);

namespace App\Models;

use App\Contracts\ErasesPersonalData;
use App\Contracts\ExportsPersonalData;
use App\Traits\HasPersonalData;
use App\Traits\HasUuid;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/**
 * A table's filter, tab, sort and layout under a name, owned by one user and
 * optionally shared with everyone in the owner's panel.
 *
 * @property array<string, mixed> $state
 *
 * @mixin IdeHelperSavedTableView
 */
#[Fillable(['user_id', 'panel', 'table_key', 'name', 'state', 'is_shared'])]
final class SavedTableView extends Model implements AuditableContract, ErasesPersonalData, ExportsPersonalData
{
    /** @use HasFactory<\Database\Factories\SavedTableViewFactory> */
    use Auditable, HasFactory, HasPersonalData, HasUuid;

    /**
     * A model-level list replaces the global one rather than merging with it, so
     * the secret columns repeat here. `state` stays out of the trail because the
     * filter values in it are whatever the user searched for.
     *
     * @var list<string>
     */
    protected $auditExclude = [
        'state',
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'api_token',
    ];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['state' => 'array', 'is_shared' => 'boolean'];
    }
}
