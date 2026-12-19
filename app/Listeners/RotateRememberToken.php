<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Models\User;
use Illuminate\Support\Str;
use Spatie\Permission\Events\RoleAttachedEvent;
use Spatie\Permission\Events\RoleDetachedEvent;

/**
 * A role change can move a user to a panel with another sign-in method, and a
 * remember cookie issued under the old one must not carry over: it never passed
 * the new method's code step. Rotating the token voids every older cookie.
 */
final class RotateRememberToken
{
    public function handle(RoleAttachedEvent|RoleDetachedEvent $event): void
    {
        if ($event->model instanceof User && $event->model->exists) {
            $event->model->forceFill(['remember_token' => Str::random(60)])->saveQuietly();
        }
    }
}
