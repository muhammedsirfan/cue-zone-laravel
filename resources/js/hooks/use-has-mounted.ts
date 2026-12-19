import { useEffect, useState } from "react";

/**
 * `true` only after the component has mounted on the client. Use it to gate
 * rendering of components that must not run during SSR — e.g. anything that
 * subscribes to Laravel Echo, since those hooks open a WebSocket during render.
 *
 * Gate at the *parent* (render the client-only child conditionally); never
 * call a hook conditionally inside one component.
 */
export function useHasMounted(): boolean {
  const [mounted, setMounted] = useState(false);

  useEffect(() => setMounted(true), []);

  return mounted;
}
