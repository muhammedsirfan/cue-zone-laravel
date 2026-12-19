<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\Customer;

use App\Http\Requests\BaseFormRequest;
use App\Support\Uploads\UploadType;
use Illuminate\Validation\Rule;

/**
 * One file per request: an array of files fails the `file` rule. The file must
 * satisfy its type's rules from `config/uploads.php`.
 */
final class StoreUploadRequest extends BaseFormRequest
{
    /** A customer holds no permissions, so a type that asks for one is staff-only, and a type must opt in with `api`. Refused before the file is read. */
    public function authorize(): bool
    {
        $type = $this->input('type');

        if (! is_string($type) || ! UploadType::exists($type)) {
            return true;
        }

        $uploadType = UploadType::make($type);

        return $uploadType->permission() === null && $uploadType->stagedThroughApi();
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $type = $this->input('type');

        return [
            'type' => ['required', 'string', Rule::in(UploadType::names())],
            'file' => ['required', ...(is_string($type) && UploadType::exists($type) ? UploadType::make($type)->rules() : ['file'])],
        ];
    }
}
