<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Customer\AppStatusResource;
use App\Support\Api\AppStatus;

/**
 * The one public endpoint of the mobile API: the app reads it before it has, or
 * needs, a token.
 */
final class AppStatusController extends Controller
{
    public function __invoke(AppStatus $status): AppStatusResource
    {
        return AppStatusResource::make($status);
    }
}
