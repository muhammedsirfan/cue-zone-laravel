import {
  type Cell,
  type Column,
  type ColumnDef,
  columnFilteringFeature,
  columnOrderingFeature,
  columnPinningFeature,
  columnResizingFeature,
  columnSizingFeature,
  columnVisibilityFeature,
  createTableHook,
  globalFilteringFeature,
  type Header,
  type HeaderGroup,
  metaHelper,
  type ReactTable,
  type Row,
  type RowData,
  rowPaginationFeature,
  rowSelectionFeature,
  rowSortingFeature,
  type TableOptions,
  type TableState,
  tableFeatures,
} from "@tanstack/react-table";
import type { DataTableColumnMeta } from "@/types/data-table";

/**
 * The TanStack Table v9 feature set for every table in this app. v9 features are
 * opt-in and tree-shakeable, so anything not listed here is excluded from the
 * bundle and from the instance types.
 *
 * Faceting is absent and could not work here: its APIs need a row-model factory,
 * and a client-side one would only ever see the current page, since every table
 * is server-paginated. Filter bounds come from `columnDef.meta.range` instead.
 *
 * No row-model factories are registered either — `manualFiltering`, `manualSorting`
 * and `manualPagination` are all true, so client-side models would be dead weight.
 */
export const appTableFeatures = tableFeatures({
  columnFilteringFeature,
  /**
   * Type-only slot: replaces v8's global `declare module` augmentation of
   * `ColumnMeta`. The value is phantom and stripped at runtime.
   */
  columnMeta: metaHelper<DataTableColumnMeta>(),
  /**
   * Owns `column.getIsFirstColumn()` / `getIsLastColumn()`, which
   * `getCommonPinningStyles` uses to draw the pinned-edge shadow. Easy to
   * mistake for part of the pinning feature.
   */
  columnOrderingFeature,
  columnPinningFeature,
  columnResizingFeature,
  /**
   * Required by every table, not just resizable ones: `getCommonPinningStyles`
   * calls `column.getSize()` for each cell and header.
   */
  columnSizingFeature,
  /** Owns `row.getVisibleCells()` as well as the show/hide column menu. */
  columnVisibilityFeature,
  globalFilteringFeature,
  rowPaginationFeature,
  rowSelectionFeature,
  rowSortingFeature,
});

export type AppFeatures = typeof appTableFeatures;
export type AppTableState = TableState<AppFeatures>;

/**
 * The state slices subscribed at the `useTable` boundary — i.e. the ones whose
 * changes re-render whatever page renders the table.
 *
 * v9 only re-renders for the slices a selector actually reads, and `table.state`
 * only carries those slices (reading anything else is a type error by design).
 * `columnPinning`, `columnResizing` and `columnSizing` are deliberately absent:
 * they change while a resize handle is dragged, so `DataTable` subscribes to
 * them at its own boundary instead of re-rendering the whole page per mousemove.
 */
export type AppSelectedTableState = Pick<
  AppTableState,
  | "columnFilters"
  | "columnVisibility"
  | "globalFilter"
  | "pagination"
  | "rowSelection"
  | "sorting"
>;

/** Module-scoped so the subscription isn't torn down on every render. */
export const selectAppTableState = (
  state: AppTableState
): AppSelectedTableState => ({
  columnFilters: state.columnFilters,
  columnVisibility: state.columnVisibility,
  globalFilter: state.globalFilter,
  pagination: state.pagination,
  rowSelection: state.rowSelection,
  sorting: state.sorting,
});

/**
 * Binds the feature set and the options shared by every table in this app once,
 * so `useDataTable` only supplies what actually varies per table. Per-call
 * options override these.
 */
export const { useAppTable } = createTableHook({
  // TanStack resizes live (`onChange`) so pinned offsets and widths track the
  // drag; callers opt in with `enableColumnResizing`/`enableColumnPinning`.
  columnResizeMode: "onChange",
  enableRowSelection: true,
  features: appTableFeatures,
  manualFiltering: true,
  manualPagination: true,
  manualSorting: true,
});

/**
 * Aliases that bind `AppFeatures` once so the rest of the app keeps writing
 * `AppTable<User>` instead of `Table<AppFeatures, User>`.
 *
 * Note `AppTable` wraps `ReactTable`, not the core `Table`: `table.state` (the
 * v9 replacement for `table.getState()`) and `table.Subscribe` only exist on the
 * React wrapper.
 */
export type AppTable<TData extends RowData> = ReactTable<
  AppFeatures,
  TData,
  AppSelectedTableState
>;
export type AppRow<TData extends RowData> = Row<AppFeatures, TData>;
export type AppCell<TData extends RowData, TValue = unknown> = Cell<
  AppFeatures,
  TData,
  TValue
>;
export type AppColumn<TData extends RowData, TValue = unknown> = Column<
  AppFeatures,
  TData,
  TValue
>;
export type AppHeader<TData extends RowData, TValue = unknown> = Header<
  AppFeatures,
  TData,
  TValue
>;
export type AppHeaderGroup<TData extends RowData> = HeaderGroup<
  AppFeatures,
  TData
>;
export type AppColumnDef<TData extends RowData, TValue = unknown> = ColumnDef<
  AppFeatures,
  TData,
  TValue
>;
export type AppTableOptions<TData extends RowData> = TableOptions<
  AppFeatures,
  TData
>;

/**
 * Lives here rather than in `@/types/data-table` so that module stays free of
 * any dependency on the feature set (which would be an import cycle).
 */
export type DataTableRowAction<TData extends RowData> = {
  row: AppRow<TData>;
  variant: "update" | "delete";
};
