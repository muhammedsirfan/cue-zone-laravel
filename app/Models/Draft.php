<?php

declare(strict_types=1);

namespace App\Models;

use App\Contracts\ErasesPersonalData;
use App\Contracts\ExportsPersonalData;
use App\Traits\HasPersonalData;
use App\Traits\HasUuid;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A form the user started and did not finish, held server-side so it survives the
 * tab closing and can be answered by an access request after erasure.
 *
 * @property array<string, mixed> $payload
 *
 * @mixin IdeHelperDraft
 */
#[Fillable(['user_id', 'form_key', 'payload'])]
final class Draft extends Model implements ErasesPersonalData, ExportsPersonalData
{
    /** @use HasFactory<\Database\Factories\DraftFactory> */
    use HasFactory, HasPersonalData, HasUuid, MassPrunable;

    /**
     * Drop anything whose key names a password, at every depth.
     *
     * The payload is whatever the submitting page sent, so a draft routinely
     * captures a password field the user typed and then cleared — a half-filled
     * form is the normal case, not an edge one. Stripping on the way in means
     * the secret is never written, rather than written and then forgotten.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public static function stripSecrets(array $payload): array
    {
        $clean = [];

        foreach ($payload as $key => $value) {
            if (is_string($key) && str_contains(mb_strtolower($key), 'password')) {
                continue;
            }

            $clean[$key] = is_array($value) ? self::stripSecrets($value) : $value;
        }

        return $clean;
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * A draft nobody came back to. Long enough that an abandoned tab is not a
     * data-retention problem, short enough that the table stays small — the
     * autosave rewrites `updated_at` on every keystroke burst.
     *
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        return self::query()->where('updated_at', '<', now()->subDays(30));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['payload' => 'array'];
    }
}
