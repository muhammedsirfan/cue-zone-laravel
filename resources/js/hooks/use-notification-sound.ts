import { useCallback, useSyncExternalStore } from "react";

export const STORAGE_KEY = "notification-sound-muted";

const VOLUME = 0.15;
/** Two short tones, rising: a chime that reads as "something arrived". */
const TONES = [
  { frequency: 660, start: 0 },
  { frequency: 880, start: 0.12 },
] as const;
const TONE_SECONDS = 0.18;
// A toast and the bell's refresh can both report one arrival; chime once.
const THROTTLE_MS = 1500;

export type NotificationSound = {
  play: () => void;
  muted: boolean;
  setMuted: (muted: boolean) => void;
};

const subscribers = new Set<() => void>();
// Used only while storage is blocked, so the mute still holds for this page view.
let mutedWithoutStorage = false;
let context: AudioContext | null = null;
let userHasInteracted = false;
let lastPlayedAt = Number.NEGATIVE_INFINITY;

function readMuted(): boolean {
  try {
    return localStorage.getItem(STORAGE_KEY) === "1";
  } catch {
    return mutedWithoutStorage;
  }
}

function writeMuted(value: boolean): void {
  try {
    localStorage.setItem(STORAGE_KEY, value ? "1" : "0");
  } catch {
    mutedWithoutStorage = value;
  }

  for (const notify of subscribers) {
    notify();
  }
}

function subscribe(notify: () => void): () => void {
  // Another tab's toggle arrives as a `storage` event; this tab's own writes do not.
  const onStorage = (event: StorageEvent) => {
    if (event.key === STORAGE_KEY || event.key === null) {
      notify();
    }
  };

  subscribers.add(notify);
  window.addEventListener("storage", onStorage);

  return () => {
    subscribers.delete(notify);
    window.removeEventListener("storage", onStorage);
  };
}

function serverSnapshot(): boolean {
  return false;
}

const GESTURES = ["pointerdown", "keydown", "touchstart"] as const;

function markInteracted(): void {
  userHasInteracted = true;

  // iOS Safari only unlocks a context created and resumed inside a gesture
  // handler, so a later chime from a poll would stay silent otherwise.
  try {
    audioContext()
      ?.resume?.()
      .catch(() => undefined);
  } catch {
    // Audio unavailable; play() already tolerates that.
  }

  for (const gesture of GESTURES) {
    window.removeEventListener(gesture, markInteracted);
  }
}

// Browsers keep audio locked until the user has acted on the page; playing
// earlier is silently refused at best and logged as a warning at worst.
if (typeof window !== "undefined") {
  for (const gesture of GESTURES) {
    window.addEventListener(gesture, markInteracted, { passive: true });
  }
}

function audioContext(): AudioContext | null {
  const Constructor =
    window.AudioContext ??
    (window as unknown as { webkitAudioContext?: typeof AudioContext })
      .webkitAudioContext;

  if (!Constructor) {
    return null;
  }

  context ??= new Constructor();

  return context;
}

function chime(): void {
  const audio = audioContext();

  if (!audio) {
    return;
  }

  audio.resume?.().catch(() => undefined);

  for (const { frequency, start } of TONES) {
    const oscillator = audio.createOscillator();
    const gain = audio.createGain();
    const begin = audio.currentTime + start;

    oscillator.type = "sine";
    oscillator.frequency.value = frequency;
    gain.gain.setValueAtTime(VOLUME, begin);
    gain.gain.exponentialRampToValueAtTime(0.0001, begin + TONE_SECONDS);

    oscillator.connect(gain);
    gain.connect(audio.destination);
    oscillator.start(begin);
    oscillator.stop(begin + TONE_SECONDS);
  }
}

/**
 * Plays a short synthesized chime unless the user muted it; the choice is kept
 * in local storage, so it follows the browser rather than the account. Every
 * instance reads the same store, so the bell's switch and the layout's
 * listener always agree.
 */
export function useNotificationSound(): NotificationSound {
  const muted = useSyncExternalStore(subscribe, readMuted, serverSnapshot);

  const play = useCallback(() => {
    const now = Date.now();

    if (readMuted() || !userHasInteracted || now - lastPlayedAt < THROTTLE_MS) {
      return;
    }

    lastPlayedAt = now;

    try {
      chime();
    } catch {
      // Audio unavailable; the notification itself still shows.
    }
  }, []);

  return { muted, play, setMuted: writeMuted };
}
