<?php

declare(strict_types=1);

namespace App\Traits;

use App\Enums\StatusEnum;
use Illuminate\Database\Eloquent\Builder;

trait HasStatus
{
    public function initializeHasStatus(): void
    {
        if (! in_array('status', $this->fillable)) {
            $this->fillable[] = 'status';
        }
    }

    /**
     * Scope a query to only include models where status is 1 (Enabled).
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', StatusEnum::Enabled->value);
    }

    /**
     * Scope a query to include models where status matches the given value.
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeStatus(Builder $query, int $status = StatusEnum::Disabled->value): Builder
    {
        return $query->where('status', $status);
    }
}
