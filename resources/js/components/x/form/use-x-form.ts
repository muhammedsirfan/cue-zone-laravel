import type { InertiaPrecognitiveFormProps } from "@inertiajs/react";
import { createContext, useContext } from "react";

/**
 * The Inertia form (with Precognition) shared to field components. Field
 * components read/write `data`/`setData`/`errors` and call `validate(name)`
 * by field name, so the value is intentionally loosely typed here.
 */
// biome-ignore lint/suspicious/noExplicitAny: form data shape is per-form/dynamic
export type XFormApi = InertiaPrecognitiveFormProps<Record<string, any>>;

export const XFormContext = createContext<XFormApi | null>(null);

export function useXForm(): XFormApi {
  const context = useContext(XFormContext);

  if (!context) {
    throw new Error("useXForm must be used within an <XForm> / <XFormSheet>.");
  }

  return context;
}

export const XFormSubmitContext = createContext<(() => void) | null>(null);

/**
 * The form's own submit, for a button that replaces Submit. Unlike
 * `form.submit()` it flushes debounced fields, ignores a second press while
 * one is in flight and keeps the history blocker's sentinel out of history.
 */
export function useXFormSubmit(): () => void {
  const context = useContext(XFormSubmitContext);

  if (!context) {
    throw new Error(
      "useXFormSubmit must be used within an <XForm> / <XFormSheet>."
    );
  }

  return context;
}
