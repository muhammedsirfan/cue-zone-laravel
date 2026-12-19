<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * One searchable record type behind the command palette.
 *
 * The controller gates each source on its entity's read permission, takes the
 * first few rows of `query()` and shapes them through `present()`.
 */
interface SearchSource
{
    /** The group heading shown in the palette. */
    public function label(): string;

    /** The entity whose read permission gates this source. */
    public function entity(): Entity;

    /**
     * @return Builder<*>
     */
    public function query(User $user, string $term): Builder;

    /**
     * @return array{label: string, description: ?string, url: string}
     */
    public function present(Model $record, User $user): array;
}
