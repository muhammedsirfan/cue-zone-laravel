<?php

declare(strict_types=1);

namespace App\Casts;

use App\Contracts\Panel;
use App\Support\Panels;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * Casts a stored panel name to its enum case.
 *
 * Eloquent's built-in enum cast names one concrete enum class, which no longer
 * exists now that panels are split across a foundation and a project enum.
 * Unknown values read back as null rather than throwing, so a row left behind
 * by a removed panel cannot break every read of the roles table.
 *
 * @implements CastsAttributes<Panel|null, Panel|string|null>
 */
final class AsPanel implements CastsAttributes
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?Panel
    {
        return is_string($value) ? Panels::tryFrom($value) : null;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value instanceof Panel) {
            return $value->value;
        }

        return $value === null ? null : (string) $value;
    }
}
