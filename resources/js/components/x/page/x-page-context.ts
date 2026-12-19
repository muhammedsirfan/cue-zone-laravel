import { createContext, useContext, useEffect } from "react";

export type XPageHeading = {
  title?: string;
  description?: string | null;
};

export type XPageSlots = {
  /** Where a page's primary form or table puts its buttons, top right. */
  actions: HTMLElement | null;
  setHeading: (heading: XPageHeading | null) => void;
  /** False when the page titled itself, so a form or table keeps its own title in place. */
  takesHeading: boolean;
};

/**
 * The page header's slots, for the one form or table that is the page.
 *
 * A form's Save and a list's Create belong in the page header — top right,
 * sticky, where every page keeps its actions — but they are rendered by the
 * form and the table, which know their own state. They portal into these
 * slots; outside an `XPage` there are none and they render in place.
 */
export const XPageSlotsContext = createContext<XPageSlots | null>(null);

export function useXPageSlots(): XPageSlots | null {
  return useContext(XPageSlotsContext);
}

/**
 * Lends the page header a title while mounted, when the page itself did not
 * give one — a form's "Edit Acme", a table's "Invoices".
 */
export function useXPageHeading(
  heading: XPageHeading | null,
  enabled = true
): void {
  const slots = useXPageSlots();
  const title = heading?.title;
  const description = heading?.description;

  // biome-ignore lint/correctness/useExhaustiveDependencies: keyed by the strings, not the object
  useEffect(() => {
    if (!(slots && enabled && title)) {
      return;
    }
    slots.setHeading({ description, title });

    return () => slots.setHeading(null);
  }, [slots?.setHeading, enabled, title, description]);
}
