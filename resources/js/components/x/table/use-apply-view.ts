import type { ColumnFiltersState } from "@tanstack/react-table";
import { useRef } from "react";
import type { ServerTableViewState } from "@/hooks/use-server-table";
import type { SavedView, SavedViewState } from "./x-data-table-type";

type ApplyViewOptions = {
  applyState: (view: ServerTableViewState, onFinish: () => void) => void;
  applyViewState: (state: Partial<SavedViewState>) => void;
  /** The table's filters as the server last reported them. */
  seeded: { columnFilters: ColumnFiltersState; globalFilter: string };
  syncFilters: (
    columnFilters: ColumnFiltersState,
    globalFilter: string
  ) => void;
};

/**
 * Applies a saved view in one visit, restores its columns and card fields, and
 * once the visit lands pushes the server's filters into the table's own state,
 * so the chips and facets show the view instead of what was there before.
 */
export function useApplyView({
  applyState,
  applyViewState,
  seeded,
  syncFilters,
}: ApplyViewOptions): (view: SavedView) => void {
  const seededRef = useRef(seeded);
  seededRef.current = seeded;

  return (view) => {
    applyState(view.state as ServerTableViewState, () =>
      // After the render the reply caused, so `seededRef` holds the new filters.
      setTimeout(
        () =>
          syncFilters(
            seededRef.current.columnFilters,
            seededRef.current.globalFilter
          ),
        0
      )
    );
    applyViewState(view.state);
  };
}
