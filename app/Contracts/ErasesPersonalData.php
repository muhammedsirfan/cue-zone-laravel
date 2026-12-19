<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Enums\ErasureTier;

/** A source that can remove or neutralise what it holds about someone. */
interface ErasesPersonalData
{
    public static function personalDataLabel(): string;

    public static function erasureTier(): ErasureTier;

    /**
     * How many rows erasure would remove, without removing them.
     *
     * Separate from the export because not every source can export: the
     * reset-token table is keyed by email and has nothing to show a subject, but
     * `--dry-run` still has to account for it or the safety net lies.
     */
    public static function countPersonalData(PersonalDataSubject $subject): int;

    /**
     * Remove or neutralise everything this source holds about the subject.
     *
     * MUST be idempotent: a second run does nothing and returns 0. Runs inside
     * the erasure transaction, so no filesystem writes belong here — use
     * {@see PurgesExternalState} for those.
     *
     * @return int Rows affected, for the erasure receipt.
     */
    public static function erasePersonalData(PersonalDataSubject $subject): int;
}
