import type { RowData } from "@tanstack/react-table";
import type { AppColumn, AppTable } from "@/lib/table-features";

/** Whether a column filter value narrows the list (a cleared one lingers as "" or []). */
export function isActiveFilterValue(value: unknown): boolean {
  if (value === null || value === undefined) {
    return false;
  }
  if (typeof value === "string") {
    return value.trim() !== "";
  }
  if (Array.isArray(value)) {
    return value.length > 0;
  }
  if (typeof value === "object") {
    return Object.keys(value).length > 0;
  }
  return true;
}

/**
 * Clearing the table's filter state flows through onColumnFiltersChange /
 * onGlobalFilterChange, which issue the (Spatie-correct) server request to drop
 * the filter params. `true` forces a blank reset: the no-arg form resets to
 * `initialState.columnFilters`, which is the seeded (already-filtered) set.
 */
export function resetTableFilters<TData extends RowData>(
  table: AppTable<TData>
): void {
  table.resetColumnFilters(true);
  table.setGlobalFilter("");
}

/** Which edge of its pinned group the column sits on, for the scroll shadow. */
export function getPinnedEdge<TData extends RowData>(
  column: AppColumn<TData>
): "start" | "end" | undefined {
  const isPinned = column.getIsPinned();

  if (isPinned === "start" && column.getIsLastColumn("start")) {
    return "start";
  }
  if (isPinned === "end" && column.getIsFirstColumn("end")) {
    return "end";
  }
  return undefined;
}

export function getCommonPinningStyles<TData extends RowData>({
  column,
  direction = "ltr",
  withBorder = false,
}: {
  column: AppColumn<TData>;
  direction?: "ltr" | "rtl";
  withBorder?: boolean;
}): React.CSSProperties {
  const isPinned = column.getIsPinned();
  const isLastLeftPinnedColumn =
    isPinned === "start" && column.getIsLastColumn("start");
  const isFirstRightPinnedColumn =
    isPinned === "end" && column.getIsFirstColumn("end");

  // The inset shadow hugs the physical edge, which swaps sides in RTL.
  const offset = direction === "rtl" ? 4 : -4;

  let boxShadow: string | undefined;
  if (withBorder && isLastLeftPinnedColumn) {
    boxShadow = `${offset}px 0 4px -4px var(--border) inset`;
  } else if (withBorder && isFirstRightPinnedColumn) {
    boxShadow = `${-offset}px 0 4px -4px var(--border) inset`;
  }

  return {
    // Pinned cells need an opaque background so unpinned columns scroll under
    // them; unpinned cells inherit the same token, so this is unconditional.
    //
    // It reads `--row-bg` first because an opaque cell covers whatever the row
    // paints: a `<td>` paints above its `<tr>`, and this is an inline style, so
    // it beats any class. Row state (hover, selected, dragging) therefore
    // travels down as a custom property the row sets and the cells inherit —
    // see `ROW_STATE_STYLES` in `components/vendor/data-table/data-table.tsx`.
    background: "var(--row-bg, var(--background))",
    boxShadow,
    insetInlineEnd:
      isPinned === "end" ? `${column.getAfter("end")}px` : undefined,
    insetInlineStart:
      isPinned === "start" ? `${column.getStart("start")}px` : undefined,
    opacity: 1,
    position: isPinned ? "sticky" : "relative",
    width: column.getSize(),
    zIndex: isPinned ? 1 : 0,
  };
}
