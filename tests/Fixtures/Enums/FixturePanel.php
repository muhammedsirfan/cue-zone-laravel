<?php

declare(strict_types=1);

namespace Tests\Fixtures\Enums;

use App\Contracts\Panel;
use App\Enums\Concerns\RoutesPanel;

/**
 * A second panel for tests about panel ISOLATION, which need two of them.
 *
 * The foundation guarantees only the admin panel — a second one is always the
 * project's, and the demo's `ProjectPanel::Staff` disappears at
 * `foundation:init`. Deliberately not registered in {@see \App\Support\Panels}:
 * panel isolation compares the `panel` column as a string, so a role can carry
 * this value without the app having to serve a surface for it.
 */
enum FixturePanel: string implements Panel
{
    use RoutesPanel;

    case Other = 'fixture-panel';
}
