<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * bcrypt hashes the first 72 bytes and ignores the rest, so two long passwords
 * that differ only after byte 72 would sign in as one. A multibyte character
 * takes more than one byte, which is why `max:72` (characters) is not enough.
 */
final class PasswordByteLength implements ValidationRule
{
    public const int MAX_BYTES = 72;

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && mb_strlen($value, '8bit') > self::MAX_BYTES) {
            $fail(__('The :attribute field may not be longer than :max bytes.', ['max' => self::MAX_BYTES]));
        }
    }
}
