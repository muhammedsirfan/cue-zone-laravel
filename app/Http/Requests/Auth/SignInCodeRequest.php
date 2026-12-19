<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\Http\Requests\BaseFormRequest;
use App\Models\User;
use App\Support\Auth\SignInCodeStep;
use Illuminate\Contracts\Validation\ValidationRule;

final class SignInCodeRequest extends BaseFormRequest
{
    /** Only the visitor whose password step is outstanding may enter a code. */
    public function authorize(): bool
    {
        return app(SignInCodeStep::class)->pendingUser($this->session()) instanceof User;
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'digits:6'],
        ];
    }
}
