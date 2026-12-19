/**
 * Chromium fires `beforeinstallprompt` once, shortly after the initial page
 * load — long before React hydrates, and never again during Inertia's
 * client-side navigation. A component that subscribes in an effect therefore
 * misses it on every page but the one the browser happened to land on.
 *
 * This module captures the event at import time and holds it, so any component
 * mounted later can still offer the install. Import it eagerly from `app.tsx`.
 */

/** The non-standard event Chromium fires when a site is installable. */
export type BeforeInstallPromptEvent = Event & {
  prompt: () => Promise<void>;
  userChoice: Promise<{ outcome: "accepted" | "dismissed" }>;
};

let deferred: BeforeInstallPromptEvent | null = null;
const listeners = new Set<() => void>();

function notify(): void {
  for (const listener of listeners) {
    listener();
  }
}

/** Drops the held event and tells subscribers the install is gone. */
export function clearInstallPrompt(): void {
  if (deferred === null) {
    return;
  }

  deferred = null;
  notify();
}

export function getInstallPrompt(): BeforeInstallPromptEvent | null {
  return deferred;
}

export function subscribeToInstallPrompt(listener: () => void): () => void {
  listeners.add(listener);

  return () => {
    listeners.delete(listener);
  };
}

/**
 * Shows the browser's install dialog. The event is single-use, so it is
 * released either way.
 */
export async function requestInstall(): Promise<
  "accepted" | "dismissed" | "unavailable"
> {
  const event = deferred;

  if (!event) {
    return "unavailable";
  }

  await event.prompt();
  const { outcome } = await event.userChoice;

  clearInstallPrompt();

  return outcome;
}

/** Idempotent, so importing this module more than once cannot double-listen. */
let listening = false;

export function listenForInstallPrompt(): void {
  if (listening || typeof window === "undefined") {
    return;
  }

  listening = true;

  window.addEventListener("beforeinstallprompt", (event) => {
    // Suppress the browser's mini-infobar so we can prompt at a better moment.
    event.preventDefault();
    deferred = event as BeforeInstallPromptEvent;
    notify();
  });

  window.addEventListener("appinstalled", clearInstallPrompt);
}

listenForInstallPrompt();
