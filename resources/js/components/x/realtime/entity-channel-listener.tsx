import { useEcho } from "@laravel/echo-react";
import { useHasMounted } from "@/hooks/use-has-mounted";
import { asBroadcastName } from "@/hooks/use-realtime";
import type { Entity } from "@/lib/permissions";

/** Every lifecycle verb `BroadcastsToEntity` emits. */
export const ENTITY_EVENTS = [
  "created",
  "updated",
  "deleted",
  "trashed",
  "restored",
] as const;

type EntityEventPayload = { id: string | number };

type EntityChannelListenerProps = {
  entity: Entity;
  /** Lifecycle verbs to listen for. Defaults to all of {@link ENTITY_EVENTS}. */
  events?: readonly string[];
  onEvent: (payload: EntityEventPayload) => void;
};

function Subscription({
  entity,
  events = ENTITY_EVENTS,
  onEvent,
}: EntityChannelListenerProps) {
  const names = asBroadcastName([...events]);

  useEcho<EntityEventPayload>(`entity.${entity}`, names, onEvent, [
    entity,
    names.join(","),
  ]);

  return null;
}

/**
 * Subscribes to an entity's shared private channel (`entity.{entity}`, fed by
 * `App\Traits\BroadcastsToEntity`) and renders nothing.
 *
 * Mount-gated for the same reason as `UserChannelListener`: the Echo hooks open
 * a WebSocket during render, so the subscription has to live in a child that is
 * only rendered on the client — never call `useEcho` conditionally inside one
 * component.
 */
export function EntityChannelListener(props: EntityChannelListenerProps) {
  const mounted = useHasMounted();

  return mounted ? <Subscription {...props} /> : null;
}
