import { createContext, useContext, useMemo } from "react";

/**
 * Every user-facing string the form chrome renders. Override individual keys
 * per form (the `labels` prop) or app-wide by wrapping the app in
 * `XFormLabelsContext.Provider` — this is the seam for translations.
 */
export type XFormLabels = {
  submit: string;
  processing: string;
  reset: string;
  saved: string;
  validating: string;
  addItem: string;
  removeItem: string;
  reorderItem: string;
  optional: string;
  requiredHint: string;
  unsavedChanges: string;
  leaveTitle: string;
  leaveDescription: string;
  stay: string;
  leave: string;
  unsavedDot: string;
  discardTitle: string;
  discardDescription: string;
  keepEditing: string;
  discard: string;
};

export const defaultXFormLabels: XFormLabels = {
  addItem: "Add Item",
  discard: "Discard changes",
  discardDescription: "Your edits in this form will be lost.",
  discardTitle: "Discard changes?",
  keepEditing: "Keep editing",
  leave: "Leave page",
  leaveDescription: "Your changes on this page will be lost.",
  leaveTitle: "Leave without saving?",
  optional: "(optional)",
  processing: "Processing...",
  removeItem: "Remove item",
  reorderItem: "Drag to reorder",
  requiredHint: "required",
  reset: "Reset",
  saved: "Saved",
  stay: "Keep editing",
  submit: "Submit",
  unsavedChanges: "You have unsaved changes. Leave this page?",
  unsavedDot: "Unsaved changes",
  validating: "Checking...",
};

export const XFormLabelsContext = createContext<Partial<XFormLabels>>({});

/** Merges app-wide overrides with per-form overrides over the defaults. */
export function useXFormLabels(overrides?: Partial<XFormLabels>): XFormLabels {
  const inherited = useContext(XFormLabelsContext);

  return useMemo(
    () => ({ ...defaultXFormLabels, ...inherited, ...overrides }),
    [inherited, overrides]
  );
}
