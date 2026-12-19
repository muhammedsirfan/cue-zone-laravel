<?php

declare(strict_types=1);

namespace App\Contracts;

use BackedEnum;

/**
 * The machine-readable `code` of an `api/*` error, and the status it answers
 * with. The wire value is lower_snake and a shipped case is never renamed: a
 * client keys its logic on the code and shows a generic message for one it does
 * not know.
 *
 * Split across {@see \App\Enums\FoundationApiError} and
 * {@see \App\Enums\ProjectApiError}. Each case needs a key in `lang/{en,ar}/api.php`.
 */
interface ApiErrorCode extends BackedEnum
{
    public function status(): int;
}
