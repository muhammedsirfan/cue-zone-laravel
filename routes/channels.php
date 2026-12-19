<?php

declare(strict_types=1);

use App\Enums\ActionEnum;
use App\Models\Customer;
use App\Models\User;
use App\Support\Entities;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Gate;

/*
|--------------------------------------------------------------------------
| Broadcast Channels
|--------------------------------------------------------------------------
|
| The per-user private channel is the reusable target for realtime features:
| broadcast events (see App\Events\BroadcastableEvent) and broadcast
| notifications both fan out to `App.Models.User.{id}`. A user may only
| listen on their own channel.
|
| Every staff channel names the `web` guard. Without it Laravel resolves the
| default guard, which a token-authenticated broadcasting endpoint switches to
| sanctum, so a customer reaches a staff callback: one typed `User` fails with
| a 500, and an untyped one a project adds would let the customer in when its
| id matches a staff user's. The customer channel names `sanctum` instead and
| checks the account itself, see below.
|
*/

Broadcast::channel('App.Models.User.{id}', static fn (User $user, int $id): bool => $user->id === $id, ['guards' => ['web']]);

/*
 * Shared per-entity channel carrying model lifecycle events (see
 * App\Traits\BroadcastsToEntity). Listening is gated on the same read
 * permission that gates the entity's list screen, so a user can only watch
 * entities they were already allowed to see. Unknown entity names are rejected.
 */
Broadcast::channel('entity.{entity}', static function (User $user, string $entity): bool {
    $entity = Entities::tryFrom($entity);

    return $entity instanceof App\Contracts\Entity && Gate::forUser($user)->allows($entity->key(ActionEnum::Read));
}, ['guards' => ['web']]);

/*
 * A customer's own channel, authorized for the mobile app by
 * `POST api/v1/customer/broadcasting/auth`. It names the `sanctum` guard because
 * that endpoint is token-authenticated; the callback accepts any authenticatable
 * so a staff token reaching it by another route is refused, not a TypeError.
 *
 * Laravel's web `/broadcasting/auth` also resolves a bearer token through this
 * guard and skips `EnsureCustomer`, so the callback repeats its account and
 * token-ability checks, and signs only the private channel: a `presence-`
 * channel would otherwise normalise to the same name and leak the customer id.
 */
Broadcast::channel('customer.{uuid}', static fn (Authenticatable $user, string $uuid): bool => $user instanceof Customer
    && $user->isActive()
    && $user->tokenCan('customer')
    && str_starts_with((string) request()->input('channel_name'), 'private-')
    && $user->uuid === $uuid, ['guards' => ['sanctum']]);
