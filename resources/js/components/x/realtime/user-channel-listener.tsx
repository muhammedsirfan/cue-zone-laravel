import { useHasMounted } from "@/hooks/use-has-mounted";
import { useUserChannel } from "@/hooks/use-realtime";

type UserChannelListenerProps<TPayload> = {
  event: string | string[];
  onEvent: (payload: TPayload) => void;
};

function Subscription<TPayload>({
  event,
  onEvent,
}: UserChannelListenerProps<TPayload>) {
  useUserChannel<TPayload>(event, onEvent);

  return null;
}

/**
 * SSR-safe listener for events on the authenticated user's private channel.
 * Renders nothing; it only subscribes (via `useUserChannel`) once mounted on
 * the client, so it's safe to drop into any Inertia page even though Echo
 * connects during render.
 *
 * ```tsx
 * <UserChannelListener<{ status: string }>
 *   event="BackupStatusUpdated"
 *   onEvent={(e) => handle(e)}
 * />
 * ```
 *
 * Prefer this over calling `useUserChannel` directly on a page — the hook opens
 * a WebSocket during render and would crash server-side rendering.
 */
export function UserChannelListener<TPayload = Record<string, unknown>>(
  props: UserChannelListenerProps<TPayload>
) {
  const mounted = useHasMounted();

  return mounted ? <Subscription {...props} /> : null;
}
