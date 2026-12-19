<?php

declare(strict_types=1);

namespace App\Support\Privacy;

use App\Contracts\ErasesPersonalData;
use App\Contracts\ExportsPersonalData;
use App\Contracts\PurgesExternalState;
use App\Contracts\RefusesErasure;
use App\Enums\ErasureTier;
use Illuminate\Database\Eloquent\Model;
use RuntimeException;

/**
 * Everything that holds personal data, resolved from config.
 *
 * Config rather than a constant so a project registers its own models in
 * `config/project/privacy.php` without editing a foundation file — the
 * same split as {@see \App\Support\Entities}.
 */
final class PersonalDataRegistry
{
    /** @return list<class-string> */
    public static function all(): array
    {
        /** @var list<class-string> $sources */
        $sources = config('privacy.sources', []);

        return array_values(array_unique($sources));
    }

    /** @return list<class-string<ExportsPersonalData>> */
    public static function exporters(): array
    {
        return array_values(array_filter(
            self::all(),
            static fn (string $source): bool => is_a($source, ExportsPersonalData::class, true),
        ));
    }

    /**
     * @param  ErasureTier|null  $tier  Null returns every tier.
     * @return list<class-string<ErasesPersonalData>>
     */
    public static function erasers(?ErasureTier $tier = null): array
    {
        return array_values(array_filter(
            self::all(),
            static fn (string $source): bool => is_a($source, ErasesPersonalData::class, true)
                && (! $tier instanceof ErasureTier || $source::erasureTier() === $tier),
        ));
    }

    /**
     * @param  ErasureTier|null  $tier  Null returns every tier.
     * @return list<class-string<PurgesExternalState>>
     */
    public static function externalPurgers(?ErasureTier $tier = null): array
    {
        return array_values(array_filter(
            self::all(),
            static fn (string $source): bool => is_a($source, PurgesExternalState::class, true)
                // Tier-gated like the erasers: a tier-one purge must not reach
                // external state belonging to a source held back for the
                // identity tier.
                && (! $tier instanceof ErasureTier || (is_a($source, ErasesPersonalData::class, true) && $source::erasureTier() === $tier)),
        ));
    }

    /**
     * Every refusal the sources raise against erasing the subject.
     *
     * @param  list<class-string>|null  $sources  Defaults to the registered sources.
     * @return list<ErasureRefusal>
     */
    public static function refusals(Model $subject, ?array $sources = null): array
    {
        $refusals = [];

        foreach ($sources ?? self::all() as $source) {
            if (! is_a($source, RefusesErasure::class, true)) {
                continue;
            }

            $refusal = $source::erasureRefusal($subject);

            if ($refusal instanceof ErasureRefusal) {
                $refusals[] = $refusal;
            }
        }

        return $refusals;
    }

    /**
     * Fail loudly on a misconfigured registry.
     *
     * A typo here would otherwise mean a table is silently skipped during an
     * erasure — the worst available failure mode, since it looks like success.
     *
     * @throws RuntimeException
     */
    public static function validate(): void
    {
        foreach (self::all() as $source) {
            if (! class_exists($source)) {
                throw new RuntimeException("Personal data source [{$source}] does not exist.");
            }

            if (! is_a($source, ErasesPersonalData::class, true) && ! is_a($source, ExportsPersonalData::class, true)) {
                throw new RuntimeException(
                    "Personal data source [{$source}] implements neither ErasesPersonalData nor ExportsPersonalData."
                );
            }

            // Tier gating reads the tier off the eraser contract, so a purger
            // without one is silently skipped by every tiered run — it would look
            // registered and never fire.
            if (is_a($source, PurgesExternalState::class, true) && ! is_a($source, ErasesPersonalData::class, true)) {
                throw new RuntimeException(
                    "Personal data source [{$source}] purges external state but declares no erasure tier."
                );
            }

            // The operational prune never asks for a refusal, so a refusing source
            // on that tier would be deleted while it says no.
            if (is_a($source, RefusesErasure::class, true)
                && is_a($source, ErasesPersonalData::class, true)
                && $source::erasureTier() !== ErasureTier::Identity) {
                throw new RuntimeException(
                    "Personal data source [{$source}] refuses erasure, so it must be Identity tier."
                );
            }
        }
    }
}
