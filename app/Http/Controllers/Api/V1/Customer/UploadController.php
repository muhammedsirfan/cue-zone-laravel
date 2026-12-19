<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Customer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Customer\StoreUploadRequest;
use App\Http\Resources\Customer\UploadResource;
use App\Support\Api\CurrentCustomer;
use App\Support\Uploads\ApiUploads;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;

/**
 * Stages a file for the signed-in customer. The returned `upload_token` is what a
 * later request submits to attach the file.
 */
final class UploadController extends Controller
{
    /**
     * Stage one file. The token is valid for 24 hours by default and only for its owner and type.
     */
    public function store(StoreUploadRequest $request): JsonResponse
    {
        /** @var UploadedFile $file */
        $file = $request->file('file');

        return UploadResource::make(ApiUploads::stage(CurrentCustomer::of($request), $request->string('type')->toString(), $file))
            ->response()
            ->setStatusCode(201);
    }
}
