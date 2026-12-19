import { createContext, useContext } from "react";
import { CardLayoutContext } from "@/components/vendor/data-table/data-table-cards";
import { useAbility } from "@/hooks/use-ability";
import type { Entity } from "@/lib/permissions";

/**
 * The entity of the surrounding `XDataTable`, so inline cells can gate
 * themselves without every page threading a permission down by hand.
 */
export const CellEntityContext = createContext<Entity | undefined>(undefined);

/**
 * Called after any inline cell saves, so the surrounding list can refresh what
 * the edit changes beyond the cell itself: tab counts, the summary strip, a
 * parent's "1 of 2 active".
 */
export const CellSavedContext = createContext<(() => void) | undefined>(
  undefined
);

/** Whether the cell renders inside a phone card, which only ever shows values. */
export function useIsCardCell(): boolean {
  return useContext(CardLayoutContext);
}

/**
 * Whether inline cell editing is allowed here.
 *
 * Editable cells PATCH a `.../cell` endpoint that requires the entity's update
 * permission. Without this they render as live controls for read-only users:
 * the value flips optimistically, the request 403s, and it snaps back with a
 * "Retry" that can only fail again.
 *
 * A phone card never edits in place: editing happens on the record.
 *
 * Tables that declare no `entity` stay editable — the surrounding page is
 * responsible for gating those, and failing closed here would silently break
 * existing cells.
 */
export function useCellEditable(): boolean {
  const entity = useContext(CellEntityContext);
  const { canUpdate } = useAbility(entity);
  const inCard = useIsCardCell();

  // Fail closed. `entity` is optional on the type, so a table that forgets it
  // would otherwise render every inline cell editable for a read-only user —
  // the opposite of what .ai/rules/js.md requires.
  return !inCard && entity !== undefined && canUpdate;
}
