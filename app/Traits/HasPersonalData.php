<?php

declare(strict_types=1);

namespace App\Traits;

use App\Contracts\PersonalDataSubject;
use App\Enums\ErasureTier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * Makes an Eloquent model with a `user_id` a complete personal-data source.
 *
 * A model opts in by implementing {@see \App\Contracts\ErasesPersonalData} and
 * {@see \App\Contracts\ExportsPersonalData} and adding this trait; only the
 * defaults it genuinely differs from need overriding.
 *
 * @phpstan-require-extends Model
 */
trait HasPersonalData
{
    public static function personalDataLabel(): string
    {
        return Str::snake(Str::pluralStudly(class_basename(static::class)));
    }

    public static function erasureTier(): ErasureTier
    {
        return ErasureTier::Operational;
    }

    /** @return iterable<int, array<string, mixed>> */
    public static function exportPersonalData(PersonalDataSubject $subject): iterable
    {
        foreach (static::personalDataQuery($subject)->cursor() as $record) {
            yield $record->toPersonalDataArray();
        }
    }

    public static function countPersonalData(PersonalDataSubject $subject): int
    {
        return static::personalDataQuery($subject)->count();
    }

    public static function erasePersonalData(PersonalDataSubject $subject): int
    {
        $query = static::personalDataQuery($subject);

        // forceDelete, not delete: a trashed row still holds the data we were
        // asked to remove.
        return in_array(SoftDeletes::class, class_uses_recursive(static::class), true)
            ? $query->forceDelete()
            : $query->delete();
    }

    /**
     * @return array<string, mixed>
     *
     * Appended attributes are dropped. `attributesToArray()` runs `$appends`,
     * which is the usual home for `url()` / `full_name` accessors — so a model
     * adding one would silently start exporting a signed URL or a derived
     * identity, in the one place nobody thinks to check. Opt an append back in by
     * naming it in `personalDataInclude()`.
     *
     * This does NOT cover an accessor defined on a real column name — that value
     * is a column as far as this is concerned, so an accessor returning a signed
     * URL for a stored path will be exported. Use `personalDataExcept()` there.
     */
    public function toPersonalDataArray(): array
    {
        // Only appends that are NOT real columns. A model that both appends and
        // stores the same name would otherwise lose the stored column from the
        // export entirely, silently under-reporting what is held.
        $appended = array_diff(
            $this->getArrayableAppends(),
            array_keys($this->getAttributes()),
            static::personalDataInclude(),
        );

        // `$hidden` is already applied by attributesToArray(); personalDataExcept
        // is for values that serialise fine but must not leave the system.
        return collect($this->attributesToArray())
            ->except([...$appended, ...static::personalDataExcept()])
            ->all();
    }

    /** @return Builder<static> */
    protected static function personalDataQuery(PersonalDataSubject $subject): Builder
    {
        $query = static::query()->where(static::personalDataOwnerKey(), $subject->getKey());

        return in_array(SoftDeletes::class, class_uses_recursive(static::class), true)
            ? $query->withTrashed()
            : $query;
    }

    protected static function personalDataOwnerKey(): string
    {
        return 'user_id';
    }

    /**
     * Columns never exported. Merged with `$hidden`, so this is for values that
     * are serialisable but must not leave the system — tokens, hashes.
     *
     * @return list<string>
     */
    protected static function personalDataExcept(): array
    {
        return [];
    }

    /**
     * Appended attributes that SHOULD appear in an export.
     *
     * @return list<string>
     */
    protected static function personalDataInclude(): array
    {
        return [];
    }
}
