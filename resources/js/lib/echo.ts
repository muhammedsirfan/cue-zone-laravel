import { configureEcho } from "@laravel/echo-react";

/**
 * Configure Laravel Echo once for the whole app (Reverb driver, Pusher
 * protocol). Imported by the page resolver in `app.tsx` before any non-auth
 * page renders, so every `use-realtime` hook shares this single connection.
 *
 * Guarded to the browser: Echo/Pusher touch WebSocket + browser globals, so it
 * must never run during SSR. Realtime hooks connect during render, so the
 * components using them are also client-only (see `useHasMounted` and
 * `@/components/x/realtime/*`). Reads `VITE_REVERB_*` (see `.env`).
 */
if (typeof window !== "undefined") {
  const reverbPort = Number(import.meta.env.VITE_REVERB_PORT ?? 8080);

  configureEcho({
    broadcaster: "reverb",
    enabledTransports: ["ws", "wss"],
    forceTLS: (import.meta.env.VITE_REVERB_SCHEME ?? "https") === "https",
    key: import.meta.env.VITE_REVERB_APP_KEY,
    wsHost: import.meta.env.VITE_REVERB_HOST,
    wsPort: reverbPort,
    wssPort: reverbPort,
  });
}
