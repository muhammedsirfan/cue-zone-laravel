<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Enums\LoginMethod;
use BackedEnum;

/**
 * An application "surface" a user experiences after login — its own navigation,
 * layout, and landing page. A role belongs to exactly one panel and a user
 * inherits their panel from their single assigned role.
 *
 * Split across {@see \App\Enums\FoundationPanel} and
 * {@see \App\Enums\ProjectPanel}; resolve through {@see \App\Support\Panels}.
 */
interface Panel extends BackedEnum
{
    /** The named route a member of this panel lands on after login. */
    public function home(): string;

    /** How this panel's users sign in. */
    public function loginMethod(): LoginMethod;

    /** The named route a guest on this panel's paths is sent to. */
    public function loginRoute(): string;

    /**
     * Qualify a route suffix with this panel's name prefix, e.g. for the staff
     * panel `roles.index` becomes `staff.roles.index`.
     */
    public function route(string $suffix): string;
}
