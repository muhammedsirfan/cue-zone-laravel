<?php

declare(strict_types=1);

namespace App\Support\Privacy\Sources;

use App\Contracts\ErasesPersonalData;
use App\Contracts\ExportsPersonalData;
use App\Contracts\PersonalDataSubject;
use App\Enums\ErasureTier;
use App\Models\User;
use Laravel\Sanctum\PersonalAccessToken;

/** API tokens. The token itself is a credential and never leaves the system. */
final class PersonalAccessTokenSource implements ErasesPersonalData, ExportsPersonalData
{
    public static function personalDataLabel(): string
    {
        return 'api_tokens';
    }

    public static function erasureTier(): ErasureTier
    {
        return ErasureTier::Operational;
    }

    /** @return iterable<int, array<string, mixed>> */
    public static function exportPersonalData(PersonalDataSubject $subject): iterable
    {
        foreach (self::query($subject)->cursor() as $token) {
            yield [
                'name' => $token->name,
                'abilities' => $token->abilities,
                'last_used_at' => $token->last_used_at?->toIso8601String(),
                'expires_at' => $token->expires_at?->toIso8601String(),
                'created_at' => $token->created_at?->toIso8601String(),
            ];
        }
    }

    public static function countPersonalData(PersonalDataSubject $subject): int
    {
        return self::query($subject)->count();
    }

    public static function erasePersonalData(PersonalDataSubject $subject): int
    {
        return self::query($subject)->delete();
    }

    /** @return \Illuminate\Database\Eloquent\Builder<PersonalAccessToken> */
    private static function query(PersonalDataSubject $subject)
    {
        return PersonalAccessToken::query()
            ->where('tokenable_type', new User()->getMorphClass())
            ->where('tokenable_id', $subject->getKey());
    }
}
