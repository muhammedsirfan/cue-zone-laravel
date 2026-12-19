<?php

declare(strict_types=1);

namespace App\Rules;

use App\Models\ApiUpload;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * An `upload_token` the given owner staged for the given upload type that has not
 * expired. A token another owner staged, or one of another type, fails like an
 * unknown one.
 */
final readonly class OwnedApiUpload implements ValidationRule
{
    public function __construct(
        private Model $owner,
        private string $type,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $owned = is_string($value) && Str::isUuid($value) && ApiUpload::query()
            ->where('uuid', $value)
            ->whereMorphedTo('owner', $this->owner)
            ->where('type', $this->type)
            ->where('expires_at', '>', now())
            ->exists();

        if (! $owned) {
            $fail('The :attribute field must be a file you uploaded.')->translate();
        }
    }
}
