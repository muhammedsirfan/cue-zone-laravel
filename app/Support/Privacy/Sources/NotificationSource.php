<?php

declare(strict_types=1);

namespace App\Support\Privacy\Sources;

use App\Contracts\ErasesPersonalData;
use App\Contracts\ExportsPersonalData;
use App\Contracts\PersonalDataSubject;
use App\Enums\ErasureTier;
use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;

/** The in-app inbox: message bodies addressed to a named person. */
final class NotificationSource implements ErasesPersonalData, ExportsPersonalData
{
    public static function personalDataLabel(): string
    {
        return 'notifications';
    }

    public static function erasureTier(): ErasureTier
    {
        return ErasureTier::Operational;
    }

    /** @return iterable<int, array<string, mixed>> */
    public static function exportPersonalData(PersonalDataSubject $subject): iterable
    {
        foreach (self::query($subject)->cursor() as $notification) {
            yield [
                'type' => $notification->type,
                'data' => $notification->data,
                'read_at' => $notification->read_at?->toIso8601String(),
                'created_at' => $notification->created_at?->toIso8601String(),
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

    /** @return \Illuminate\Database\Eloquent\Builder<DatabaseNotification> */
    private static function query(PersonalDataSubject $subject)
    {
        return DatabaseNotification::query()
            ->where('notifiable_type', new User()->getMorphClass())
            ->where('notifiable_id', $subject->getKey());
    }
}
