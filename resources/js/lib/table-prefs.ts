import { useMemo, useSyncExternalStore } from "react";

const listeners = new Map<string, Set<() => void>>();

function parsePref<T>(
  raw: string | null,
  fallback: T,
  guard: (value: unknown) => value is T
): T {
  if (raw === null) {
    return fallback;
  }

  try {
    const parsed: unknown = JSON.parse(raw);

    return guard(parsed) ? parsed : fallback;
  } catch {
    return fallback;
  }
}

export function readPref<T>(
  key: string,
  fallback: T,
  guard: (value: unknown) => value is T
): T {
  if (typeof window === "undefined") {
    return fallback;
  }

  return parsePref(localStorage.getItem(key), fallback, guard);
}

export function writePref(key: string, value: unknown): void {
  localStorage.setItem(key, JSON.stringify(value));

  for (const listener of listeners.get(key) ?? []) {
    listener();
  }
}

export function subscribePref(key: string, callback: () => void): () => void {
  const forKey = listeners.get(key) ?? new Set<() => void>();
  listeners.set(key, forKey);
  forKey.add(callback);

  // `key` is null when another tab calls `localStorage.clear()`.
  const onStorage = (event: StorageEvent) => {
    if (event.key === key || event.key === null) {
      callback();
    }
  };
  window.addEventListener("storage", onStorage);

  return () => {
    forKey.delete(callback);
    window.removeEventListener("storage", onStorage);
  };
}

/**
 * The snapshot is the raw string, not the parsed value: `useSyncExternalStore`
 * needs a stable reference between reads, and `JSON.parse` returns a new object
 * every time.
 */
export function usePref<T>(
  key: string,
  fallback: T,
  guard: (value: unknown) => value is T
): T {
  const raw = useSyncExternalStore(
    (callback) => subscribePref(key, callback),
    () => localStorage.getItem(key),
    () => null
  );

  // biome-ignore lint/correctness/useExhaustiveDependencies: fallback and guard are module constants at every call site
  return useMemo(() => parsePref(raw, fallback, guard), [raw]);
}
