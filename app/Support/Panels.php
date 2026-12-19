<?php

declare(strict_types=1);

namespace App\Support;

use App\Contracts\Panel;
use App\Enums\FoundationPanel;
use App\Enums\ProjectPanel;
use LogicException;
use ValueError;

/**
 * Resolves a panel across the foundation's and the project's enums.
 */
final class Panels
{
    /** @var list<Panel> */
    private static array $registeredByTests = [];

    /**
     * @return list<Panel>
     */
    public static function all(): array
    {
        return [...FoundationPanel::cases(), ...ProjectPanel::cases(), ...self::$registeredByTests];
    }

    /**
     * Tests only: a panel the app does not define, for behaviour the shipped
     * panels cannot show (a second login method). `Tests\TestCase` clears it.
     */
    public static function registerForTests(Panel ...$panels): void
    {
        if (! app()->runningUnitTests()) {
            throw new LogicException('Panels can only be registered by tests.');
        }

        self::$registeredByTests = array_values($panels);
    }

    /** Whether any panel's users sign in at the emailed-code form. */
    public static function signInWithCode(): bool
    {
        return array_any(self::all(), static fn (Panel $panel): bool => $panel->loginMethod()->signsInWithCode());
    }

    public static function tryFrom(string $value): ?Panel
    {
        foreach (self::all() as $panel) {
            if ($panel->value === $value) {
                return $panel;
            }
        }

        return null;
    }

    public static function from(string $value): Panel
    {
        return self::tryFrom($value) ?? throw new ValueError(
            "\"{$value}\" is not a valid panel.",
        );
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (Panel $panel): string => $panel->value, self::all());
    }
}
