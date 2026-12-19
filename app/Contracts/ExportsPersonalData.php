<?php

declare(strict_types=1);

namespace App\Contracts;

/**
 * A source that can say what it holds about someone, for an access request.
 *
 * Static and query-agnostic on purpose: `sessions`, `password_reset_tokens` and
 * `audits` have no first-party model, so a plain support class has to be able to
 * implement the same contract an Eloquent model does.
 */
interface ExportsPersonalData
{
    /** The key this source appears under in an export, e.g. `devices`. */
    public static function personalDataLabel(): string;

    /**
     * Rows held about the subject, already free of secrets.
     *
     * @return iterable<int, array<string, mixed>>
     */
    public static function exportPersonalData(PersonalDataSubject $subject): iterable;
}
