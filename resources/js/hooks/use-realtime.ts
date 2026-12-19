import { usePage } from "@inertiajs/react";
import { useEcho, useEchoNotification } from "@laravel/echo-react";
import type { DependencyList } from "react";
import type { SharedData } from "@/types";

/**
 * Reusable realtime helpers for the authenticated user's private channel
 * `App.Models.User.{id}` (see routes/channels.php and App\Events\BroadcastableEvent).
 * They centralize the channel-naming convention + auth context so features don't
 * repeat it.
 *
 * For arbitrary channels use the raw hooks from `@laravel/echo-react` directly
 * (`useEcho`, `useEchoPublic`, `useEchoPresence`, `useEchoModel`,
 * `useConnectionStatus`); Echo is configured once in `@/lib/echo`.
 */
const userChannel = (id: number | undefined): string => `App.Models.User.${id}`;

/**
 * Prefix event names with "." so Echo takes them verbatim.
 *
 * Without the dot, Echo's EventFormatter prepends its `App.Events` namespace
 * and listens for `App\Events\Foo`, which never matches an event that named
 * itself through `broadcastAs()`. `useEchoModel` does this normalization
 * upstream but plain `useEcho` does not, so we do it here for every caller.
 */
export const asBroadcastName = (event: string | string[]): string[] =>
  (Array.isArray(event) ? event : [event]).map((name) =>
    name.startsWith(".") ? name : `.${name}`
  );

/**
 * Listen for one or more events on the authenticated user's private channel.
 * Mirrors `useEcho` minus the channel name (derived from the shared auth id).
 */
export function useUserChannel<TPayload = Record<string, unknown>>(
  event: string | string[],
  callback: (payload: TPayload) => void,
  dependencies?: DependencyList
) {
  const { auth } = usePage<SharedData>().props;

  return useEcho<TPayload>(
    userChannel(auth.user?.id),
    asBroadcastName(event),
    callback,
    dependencies
  );
}

/**
 * Listen for broadcast notifications delivered to the authenticated user
 * (Laravel's `broadcast` notification channel targets `App.Models.User.{id}`).
 */
export function useUserNotification<TPayload = Record<string, unknown>>(
  callback: (payload: TPayload & { type: string }) => void,
  event?: string | string[],
  dependencies?: DependencyList
) {
  const { auth } = usePage<SharedData>().props;

  return useEchoNotification<TPayload>(
    userChannel(auth.user?.id),
    callback,
    event,
    dependencies
  );
}
