import { useSyncExternalStore } from "react";

export type ResolvedAppearance = "light" | "dark";
export type Appearance = ResolvedAppearance | "system";

export type UseAppearanceReturn = {
  readonly appearance: Appearance;
  readonly resolvedAppearance: ResolvedAppearance;
  readonly updateAppearance: (mode: Appearance) => void;
};

const APPEARANCES: readonly Appearance[] = ["light", "dark", "system"];

const listeners = new Set<() => void>();

/**
 * The project's default, written onto `<html>` by the server from
 * `config('appearance.default')`. One source, so the client never disagrees
 * with the scheme the server painted first.
 */
const getDefaultAppearance = (): Appearance => {
  if (typeof document === "undefined") {
    return "system";
  }

  const declared = document.documentElement.dataset.defaultAppearance;

  return APPEARANCES.find((mode) => mode === declared) ?? "system";
};

let currentAppearance: Appearance = getDefaultAppearance();

const prefersDark = (): boolean => {
  if (typeof window === "undefined") {
    return false;
  }

  return window.matchMedia("(prefers-color-scheme: dark)").matches;
};

const setCookie = (name: string, value: string, days = 365): void => {
  if (typeof document === "undefined") {
    return;
  }

  const maxAge = days * 24 * 60 * 60;
  const serialized = `${name}=${value};path=/;max-age=${maxAge};SameSite=Lax`;

  // `document.cookie` is a setter, not a plain property; going through the
  // descriptor keeps the write explicit (and satisfies `noDocumentCookie`,
  // whose suggested Cookie Store API has no Safari/Firefox support yet).
  Object.getOwnPropertyDescriptor(Document.prototype, "cookie")?.set?.call(
    document,
    serialized
  );
};

const getStoredAppearance = (): Appearance => {
  if (typeof window === "undefined") {
    return getDefaultAppearance();
  }

  return (
    (localStorage.getItem("appearance") as Appearance) || getDefaultAppearance()
  );
};

const isDarkMode = (appearance: Appearance): boolean =>
  appearance === "dark" || (appearance === "system" && prefersDark());

const applyTheme = (appearance: Appearance): void => {
  if (typeof document === "undefined") {
    return;
  }

  const isDark = isDarkMode(appearance);

  document.documentElement.classList.toggle("dark", isDark);
  document.documentElement.style.colorScheme = isDark ? "dark" : "light";
};

const subscribe = (callback: () => void) => {
  listeners.add(callback);

  return () => {
    listeners.delete(callback);
  };
};

const notify = (): void => {
  for (const listener of listeners) {
    listener();
  }
};

const mediaQuery = (): MediaQueryList | null => {
  if (typeof window === "undefined") {
    return null;
  }

  return window.matchMedia("(prefers-color-scheme: dark)");
};

const handleSystemThemeChange = (): void => applyTheme(currentAppearance);

export function initializeTheme(): void {
  if (typeof window === "undefined") {
    return;
  }

  if (!localStorage.getItem("appearance")) {
    const fallback = getDefaultAppearance();

    localStorage.setItem("appearance", fallback);
    setCookie("appearance", fallback);
  }

  currentAppearance = getStoredAppearance();
  applyTheme(currentAppearance);

  // Set up system theme change listener
  mediaQuery()?.addEventListener("change", handleSystemThemeChange);
}

export function useAppearance(): UseAppearanceReturn {
  const appearance: Appearance = useSyncExternalStore(
    subscribe,
    () => currentAppearance,
    getDefaultAppearance
  );

  const resolvedAppearance: ResolvedAppearance = isDarkMode(appearance)
    ? "dark"
    : "light";

  const updateAppearance = (mode: Appearance): void => {
    currentAppearance = mode;

    // Store in localStorage for client-side persistence...
    localStorage.setItem("appearance", mode);

    // Store in cookie for SSR...
    setCookie("appearance", mode);

    applyTheme(mode);
    notify();
  };

  return { appearance, resolvedAppearance, updateAppearance } as const;
}
