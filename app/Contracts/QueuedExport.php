<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Spatie\QueryBuilder\QueryBuilder;

/**
 * One table that can be exported in the background.
 *
 * A job has no request and no session, so everything the export needs comes from
 * here: who may run it, the query for the stored filters, and how a row becomes
 * cells. `authorize()` runs again at download, so losing the permission closes
 * files already built.
 */
interface QueuedExport
{
    /** Stored on the export row; lower_snake, stable. */
    public function key(): string;

    public function label(): string;

    public function authorize(User $user): bool;

    /**
     * The panels whose users may run this export: the panel the table's page
     * lives in. A permission alone is not enough, because a role can be given
     * `read` on an entity whose page its panel never shows. Checked with
     * `authorize()` by {@see \App\Support\Exports\QueuedExports::permits()}.
     *
     * @return list<Panel>
     */
    public function panels(): array;

    /** Whether only main users (holders of a built-in role) may run it, as the table's `main` route group does. */
    public function mainUserOnly(): bool;

    /**
     * The rows this user may export, narrowed by the stored filters.
     *
     * @param  array<string, mixed>  $filters  `filter[...]` values as the table sent them
     * @return QueryBuilder<*>
     */
    public function query(User $user, array $filters, ?string $sort): QueryBuilder;

    /**
     * @return array<string, string> attribute => header label
     */
    public function columns(): array;

    /**
     * @return array<string, mixed>
     */
    public function row(Model $record): array;
}
