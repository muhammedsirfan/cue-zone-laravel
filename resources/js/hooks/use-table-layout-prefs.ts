import { usePage } from "@inertiajs/react";
import type { ColumnVisibilityState, Updater } from "@tanstack/react-table";
import { useMemo } from "react";
import type { SavedViewState } from "@/components/x/table/x-data-table-type";
import { usePref, writePref } from "@/lib/table-prefs";

const NO_VISIBILITY: ColumnVisibilityState = {};

const isVisibilityState = (value: unknown): value is ColumnVisibilityState =>
  typeof value === "object" &&
  value !== null &&
  !Array.isArray(value) &&
  Object.values(value).every((entry) => typeof entry === "boolean");

const isCardFields = (value: unknown): value is string[] | null =>
  value === null ||
  (Array.isArray(value) && value.every((id) => typeof id === "string"));

/** `/admin/products?page=2` and `/admin/products` are one table. */
export function tableKeyOf(routeUrl: string): string {
  return new URL(routeUrl, "http://localhost").pathname;
}

export function useTableLayoutPrefs(
  routeUrl: string | undefined,
  columns: ReadonlyArray<{ accessorKey?: unknown; id?: string }>
): {
  /** Restores the layout a saved view stored; a key the view lacks stays as is. */
  applyViewState: (state: Partial<SavedViewState>) => void;
  cardFields: string[] | null;
  columnVisibility: ColumnVisibilityState;
  setCardFields: (fields: string[] | null) => void;
  setColumnVisibility: (updater: Updater<ColumnVisibilityState>) => void;
} {
  const pageUrl = usePage().url;
  const tableKey = tableKeyOf(routeUrl ?? pageUrl);
  const columnsKey = `x:table:${tableKey}:columns`;
  const cardsKey = `x:table:${tableKey}:cards`;
  const columnVisibility = usePref(
    columnsKey,
    NO_VISIBILITY,
    isVisibilityState
  );

  const columnIds = useMemo(
    () =>
      new Set(columns.map((column) => column.id ?? String(column.accessorKey))),
    [columns]
  );

  const setColumnVisibility = (updater: Updater<ColumnVisibilityState>) => {
    const next =
      typeof updater === "function" ? updater(columnVisibility) : updater;

    // A column removed from the code must not live on in storage.
    writePref(
      columnsKey,
      Object.fromEntries(
        Object.entries(next).filter(([id]) => columnIds.has(id))
      )
    );
  };

  return {
    // `[]` is how PHP encodes an empty map.
    applyViewState: (view) => {
      if (view.columns !== undefined) {
        setColumnVisibility(
          Array.isArray(view.columns) ? NO_VISIBILITY : view.columns
        );
      }
      if (view.cardFields !== undefined) {
        writePref(cardsKey, view.cardFields);
      }
    },
    cardFields: usePref<string[] | null>(cardsKey, null, isCardFields),
    columnVisibility,
    setCardFields: (fields) => writePref(cardsKey, fields),
    setColumnVisibility,
  };
}
