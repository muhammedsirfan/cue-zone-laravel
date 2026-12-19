<?php

declare(strict_types=1);

namespace App\Enums;

use App\Contracts\ApiErrorCode;
use Symfony\Component\HttpFoundation\Response;

/**
 * The `api/*` error codes this project defines, beyond the generic ones the
 * foundation ships.
 *
 * Adding a case needs its status in `status()` and a key in `lang/en/api.php`
 * and `lang/ar/api.php`; throw it with `ApiException::of(ProjectApiError::X)`.
 */
enum ProjectApiError: string implements ApiErrorCode
{
    public function status(): int
    {
        // PHPStan rejects an empty match. Replace this with `match ($this)` when the first case lands.
        return Response::HTTP_BAD_REQUEST;
    }
}
