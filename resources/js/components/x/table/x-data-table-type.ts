import type { RowData } from "@tanstack/react-table";
import type { Action, Entity } from "@/lib/permissions";
import type { AppColumnDef } from "@/lib/table-features";

export type XDataTableFilterCondition = {
  id: string;
  value: string | string[];
};

export type XDataTableMeta = {
  currentPage: number;
  perPage: number;
  lastPage: number;
  total: number;
  from: number | null;
  to: number | null;
  perPageOptions: number[];
};

export type XDataTableServerState = {
  filter: Record<string, string | string[]>;
  /** Preset filter-tab selection, kept out of `filter` so it isn't counted. */
  tab: Record<string, string | string[]>;
  sort: string | null;
  page: number;
  perPage: number;
};

/** What a saved view stores; every key is optional because older views lack some. */
export type SavedViewState = {
  filter: Record<string, string | string[]>;
  tab: Record<string, string | string[]>;
  sort: string | null;
  perPage: number | null;
  columns: Record<string, boolean>;
  cardFields: string[] | null;
};

export type SavedView = {
  uuid: string;
  name: string;
  state: Partial<SavedViewState>;
  shared: boolean;
  mine: boolean;
};

export type TXDataTableData<T extends RowData> = {
  rows: T[];
  meta: XDataTableMeta;
  state: XDataTableServerState;
  /** Present only when the table opted in with `DataTable::savedViews()`. */
  views?: SavedView[];
  /** The key `views` were read under; a save must use the same one. */
  viewsKey?: string;
};

/**
 * `meta` is no longer redeclared here: it now comes from `AppColumnDef` via the
 * `columnMeta` slot on `appTableFeatures`, so it stays in sync with
 * `DataTableColumnMeta` instead of shadowing it with a narrower shape.
 *
 * `T` must be a `type` alias (or otherwise have an index signature) to satisfy
 * TanStack's `RowData` constraint — an `interface` will not be assignable.
 */
export type XDataTableColumn<T extends RowData> = AppColumnDef<T> & {
  enableColumnFilter?: boolean;
  enableSorting?: boolean;
};

/**
 * Per-row route builders.
 *
 * `view` does double duty: it is the "view" row-action's target, and it is what
 * makes the whole row clickable. Declaring either a `view` entry here or a
 * `{ action: "view" }` row action turns rows into links to that record — see
 * `row-click.ts`.
 */
export type XDataTableActionRoutes<T extends RowData> = {
  view?: (row: T) => string;
  edit?: (row: T) => string;
  destroy?: (row: T) => string;
};

/** One entry in `XDataTableProps.actions` — a button in the row's action column. */
export type XDataTableAction<T> = {
  action: "edit" | "delete" | "view" | "custom";
  url?: (row: T) => string;
  icon?: React.ReactNode;
  name?: string;
  onClick?: (row: T) => void;
  /**
   * Optional per-row visibility predicate. Return `false` to hide this action
   * for the given row (e.g. only show "Login as" for impersonatable rows).
   */
  show?: (row: T) => boolean;
  /**
   * Shows the first visible primary action of a row as a labelled button beside
   * the row menu, instead of inside it.
   */
  primary?: boolean;
};

export type XDataTableTab = {
  /** Text shown on the tab. */
  label: string;
  /**
   * Column filter applied while this tab is active, e.g. `{ id: "status",
   * value: "1" }`. Omit to make an "All" tab that clears every tab-controlled
   * filter. `id` must line up with a backend `allowedFilters()` entry.
   */
  filter?: { id: string; value: string | string[] };
  /** Optional leading icon. */
  icon?: React.ReactNode;
  /** Optional count badge rendered after the label. */
  count?: number;
};

/** A tab that shows `content` in place of the table while it is selected. */
export type XDataTablePanel = {
  /** Value carried in `?view=`. */
  value: string;
  label: string;
  icon?: React.ReactNode;
  count?: number;
  content: React.ReactNode;
};

/**
 * A row carries a numeric `id`, a `uuid`, or both. Models exposed in URLs bind
 * by uuid, so the table prefers it as the row identity.
 */
export type XDataTableRow = RowData &
  ({ id: string | number } | { uuid: string });

export type XDataTableProps<T extends XDataTableRow> = {
  /**
   * Resolved table data. Optional: when omitted (and `propKey` is set) the
   * table loads the deferred prop itself and renders a skeleton until it lands.
   */
  data?: TXDataTableData<T>;
  columns: XDataTableColumn<T>[];
  /** Target URL for server-side visits (Wayfinder `.url()`). */
  routeUrl?: string;
  /** Deferred Inertia prop key backing this table (for partial reloads). */
  propKey?: string;
  /** Shown between the toolbar and the rows, for a list's summary strip. */
  summary?: React.ReactNode;
  /** The deferred prop behind `summary`, reloaded with the rows so the figures follow the filters. */
  summaryProp?: string;
  /**
   * Live-refresh the table when its model broadcasts a create/update/delete.
   *
   * Requires `entity` and `propKey`, and the model to use
   * `App\Traits\BroadcastsToEntity`. The table subscribes to the entity's
   * private channel and reloads only its own deferred prop, so the current
   * page, filters, and sort are preserved.
   */
  realtime?: boolean;
  /**
   * Below the `md` breakpoint rows render as cards by default; `"scroll"` keeps
   * the horizontally scrolling table instead.
   */
  mobileLayout?: "cards" | "scroll";
  /** Overrides the nothing-yet state; the filtered and Trash states stay generic. */
  emptyState?: { description?: string; title?: string };
  /** Typed per-row route builders; falls back to `${pathname}/${id}` variants. */
  actionRoutes?: XDataTableActionRoutes<T>;
  /**
   * Plain-text name for a row, used in accessible names ("Actions for ...",
   * "Select ..."). Defaults to the title column's value, then the row's `name`,
   * `title`, `label` or `email`.
   */
  rowLabel?: (row: T) => string;
  /** Enables drag-and-drop row reordering (best paired with a position sort). */
  enableReorder?: boolean;
  /**
   * Enables interactive column resizing: drag the right edge of a header to
   * resize, double-click to reset. Columns can opt out with `enableResizing:
   * false` and set `size`/`minSize`/`maxSize` in their `ColumnDef`.
   */
  enableColumnResizing?: boolean;
  /**
   * Enables column pinning (sticky left/right) via each header's menu. The
   * selection and actions columns are pinned to the edges automatically.
   */
  enableColumnPinning?: boolean;
  /** Endpoint that persists a new order; the table POSTs `{ ids }` on reorder. */
  reorderUrl?: string;
  /** Optional custom reorder handler; overrides the built-in `reorderUrl` POST. */
  onReorder?: (orderedIds: string[]) => void;
  /**
   * Endpoint that bulk-deletes the selected rows. When set, the table renders a
   * confirmed "Delete" action-bar button that sends `DELETE { ids }` (the rows'
   * uuids) and refreshes the deferred prop — no `onAction` wiring needed.
   */
  bulkDestroyUrl?: string;
  /**
   * Endpoint that streams the current (filtered/sorted) rows as a CSV download.
   * When set, the table renders an "Export" button that carries the live filter
   * query string so the download matches what's on screen.
   */
  exportUrl?: string;
  /**
   * The `App\Contracts\QueuedExport` key for this table. With `exportUrl`, the
   * Export menu also offers building the file in the background.
   */
  queuedExportKey?: string;
  filters?: XDataTableFilterCondition[];
  /**
   * Preset filter tabs rendered as a header above the toolbar (e.g. All /
   * Active / Inactive). Each tab applies its `filter` on click; the matching
   * tab highlights from the current server filter state. Omit to hide the bar.
   */
  tabs?: XDataTableTab[];
  sort?: { id: string; desc: boolean };
  entity?: Entity;
  title?: string;
  titleButtons?: {
    type?: "create" | "custom";
    label?: string;
    link?: string;
    onClick?: () => void;
    icon?: React.ReactNode;
    variant?:
      | "default"
      | "destructive"
      | "outline"
      | "secondary"
      | "ghost"
      | "link";
    className?: string;
  }[];

  actionBarButtons?: {
    label: string;
    variant?: "default" | "destructive" | "outline" | "secondary" | "ghost";
    className?: string;
    icon?: React.ReactNode;
    type?: "dialog" | "custom";
    dialog?: {
      title: string;
      description?: string;
      actionLabel?: string;
      cancelLabel?: string;
      icon?: React.ReactNode;
    };
    permission?: {
      entity: Entity;
      action: Action;
    };
    onAction: (selectedRows: T[]) => void;
  }[];

  actions?: XDataTableAction<T>[];
  /**
   * Adds a Trash tab listing soft-deleted rows, whose only action is Restore.
   * Returns the PATCH target for the row; needs a backend `trashed` filter.
   */
  restoreUrl?: (row: T) => string;
  /** Extra tabs, after the filter tabs, that swap the table for `content`. */
  panels?: XDataTablePanel[];
};
