<?php

declare(strict_types=1);

namespace App\Traits;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

trait HasUuid
{
    public static function bootHasUuid(): void
    {
        static::creating(function ($model): void {
            if (empty($model->uuid)) {
                $model->uuid = (string) Str::uuid7();
            }
        });
    }

    public static function findByUuid(mixed $uuid, bool $abort = true): ?static
    {
        $model = static::where('uuid', $uuid)->first();

        if ($abort && ! $model) {
            abort(404);
        }

        return $model;
    }

    public function initializeHasUuid(): void
    {
        // Only extend an explicit fillable list. Pushing onto an empty fillable
        // would flip an otherwise-unguarded model (e.g. Spatie's Role) into
        // fillable-mode and break mass assignment of its other attributes.
        if ($this->fillable !== [] && ! in_array('uuid', $this->fillable, true)) {
            $this->fillable[] = 'uuid';
        }
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    /**
     * Scope a query to only include models where uuid is eqaual.
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeWhereUuid(Builder $query, string $uuid): Builder
    {
        return $query->where('uuid', $uuid);
    }

    /**
     * Scope a query to only include models where uuid is eqaual.
     *
     * @param  Builder<static>  $query
     */
    public function scopeFirstUuid(Builder $query, string $uuid): static
    {
        return $query->where('uuid', $uuid)->firstOrFail();
    }
}
