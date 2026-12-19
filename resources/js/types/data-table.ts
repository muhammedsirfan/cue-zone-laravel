import type { ColumnSort } from "@tanstack/react-table";

/**
 * The shape of `columnDef.meta` for every table in this app.
 *
 * In v8 this was applied by augmenting TanStack's `ColumnMeta` via
 * `declare module`. In v9 it is wired up per-table through the `columnMeta`
 * slot on `appTableFeatures` (see `@/lib/table-features`), which keeps it
 * scoped to our tables and avoids having to mirror TanStack's generic
 * signature.
 */
export type DataTableColumnMeta = {
  align?: "end";
  /**
   * Starts hidden; the user can show it from the view menu. It still filters
   * and sorts, so a value folded into a richer cell keeps its column.
   */
  defaultHidden?: boolean;
  /** Drops the column while the active tab filters on this column's id, since every row then repeats it. */
  hideOnFilteredTab?: boolean;
  icon?: React.FC<React.SVGProps<SVGSVGElement>>;
  label?: string;
  mobile?: "title" | "subtitle" | "field" | "hidden";
  options?: Option[];
  placeholder?: string;
  range?: [number, number];
  /**
   * Server sorts one combined column offers instead of its own id: the header
   * menu lists an asc/desc pair per entry. Each `id` must be an allowed sort.
   */
  sortIds?: { id: string; label: string }[];
  unit?: string;
  variant?:
    | "text"
    | "number"
    | "multiSelect"
    | "select"
    | "date"
    | "range"
    | "dateRange";
};

export type Option = {
  count?: number;
  icon?: React.FC<React.SVGProps<SVGSVGElement>>;
  label: string;
  value: string;
};

export interface ExtendedColumnSort<TData> extends Omit<ColumnSort, "id"> {
  id: Extract<keyof TData, string>;
}

export type ExtendedColumnFilter<TData> = {
  id: Extract<keyof TData, string>;
  value: string | number | (string | number)[] | undefined;
};
