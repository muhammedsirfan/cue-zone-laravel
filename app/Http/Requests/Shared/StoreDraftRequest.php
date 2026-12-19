<?php

declare(strict_types=1);

namespace App\Http\Requests\Shared;

use App\Http\Requests\BaseFormRequest;
use Closure;

/**
 * Validates an autosaved form draft. The payload's shape belongs to the page that
 * saves it, so only its size is bounded here — a draft the server understood
 * would have to be migrated every time that page's form changed.
 */
final class StoreDraftRequest extends BaseFormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'form_key' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9_.-]+$/'],
            'payload' => [
                'required',
                'array',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (mb_strlen((string) json_encode($value)) > 65_536) {
                        $fail('The draft is too large.');
                    }
                },
            ],
        ];
    }
}
