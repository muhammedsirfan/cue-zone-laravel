<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The client platform a registered device belongs to. Web is registered by this
 * app; native clients register Android and Ios through the same endpoint.
 */
enum DevicePlatformEnum: string
{
    case Web = 'web';
    case Android = 'android';
    case Ios = 'ios';

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * @return array<int, array{label: string, value: string}>
     */
    public static function options(): array
    {
        return array_map(
            static fn (self $case): array => ['label' => $case->label(), 'value' => $case->value],
            self::cases(),
        );
    }

    public function label(): string
    {
        return match ($this) {
            self::Web => 'Web',
            self::Android => 'Android',
            self::Ios => 'iOS',
        };
    }
}
