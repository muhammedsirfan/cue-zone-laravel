import { usePage } from "@inertiajs/react";
import { useMemo } from "react";
import type { SharedData } from "@/types";

export type Translations = { [key: string]: string | Translations };

/**
 * Resolves a dot path against the translation tree. A missing key or a
 * non-string node returns the key itself, so a forgotten string surfaces as
 * its key in the UI instead of blank space.
 */
export function translate(
  translations: Translations,
  key: string,
  replace?: Record<string, string | number>
): string {
  let node: unknown = translations;
  for (const part of key.split(".")) {
    if (typeof node !== "object" || node === null) {
      return key;
    }
    node = (node as Translations)[part];
  }

  if (typeof node !== "string") {
    return key;
  }

  if (!replace) {
    return node;
  }

  // Longest name first, so `:names` is filled before `:name` eats its prefix.
  // split/join rather than String.replace: a value may itself contain `$&` or
  // `$1`, which replace would expand as pattern metacharacters.
  return Object.keys(replace)
    .sort((a, b) => b.length - a.length)
    .reduce(
      (text, name) => text.split(`:${name}`).join(String(replace[name])),
      node
    );
}

/** A stable translator over the translations `HandleInertiaRequests` shares. */
export function useT() {
  const { translations } = usePage<SharedData>().props;

  return useMemo(() => {
    // Fail soft: a page rendered without the shared prop still shows text.
    const strings: Translations = translations ?? {};

    return (key: string, replace?: Record<string, string | number>) =>
      translate(strings, key, replace);
  }, [translations]);
}
