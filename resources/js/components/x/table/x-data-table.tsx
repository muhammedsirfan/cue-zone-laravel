import { Link, router, useHttp, usePage } from "@inertiajs/react";
import type {
  ColumnFiltersState,
  ColumnVisibilityState,
  PaginationState,
  SortingState,
  Updater,
} from "@tanstack/react-table";
import { cn } from "cn";
import {
  Download,
  Edit,
  Eye,
  MoreHorizontal,
  Plus,
  Trash2,
  X,
} from "lucide-react";
import React, { type ReactElement, type ReactNode, useMemo } from "react";
import { createPortal } from "react-dom";
import { Button } from "@/components/shadcn/ui/button";
import { Checkbox } from "@/components/shadcn/ui/checkbox";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/shadcn/ui/dialog";
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from "@/components/shadcn/ui/dropdown-menu";
import { Separator } from "@/components/shadcn/ui/separator";
import {
  Tooltip,
  TooltipContent,
  TooltipProvider,
  TooltipTrigger,
} from "@/components/shadcn/ui/tooltip";
import { DataTable } from "@/components/vendor/data-table/data-table";
import { DataTableActionBar } from "@/components/vendor/data-table/data-table-action-bar";
import { rowTitleText } from "@/components/vendor/data-table/data-table-cards";
import { DataTableColumnHeader } from "@/components/vendor/data-table/data-table-column-header";
import {
  DataTableEmpty,
  type DataTableEmptyKind,
} from "@/components/vendor/data-table/data-table-empty";
import { DataTableSkeleton } from "@/components/vendor/data-table/data-table-skeleton";
import { DataTableTabs } from "@/components/vendor/data-table/data-table-tabs";
import { DataTableToolbar } from "@/components/vendor/data-table/data-table-toolbar";
import { DataTableViewOptions } from "@/components/vendor/data-table/data-table-view-options";
import {
  useXPageHeading,
  useXPageSlots,
} from "@/components/x/page/x-page-context";
import { EntityChannelListener } from "@/components/x/realtime/entity-channel-listener";
import { XDeferred } from "@/components/x/x-deferred";
import { store as storeExport } from "@/generated/routes/exports";
import { useAbility } from "@/hooks/use-ability";
import { useDataTable } from "@/hooks/use-data-table";
import { useIsMobile } from "@/hooks/use-mobile";
import {
  type ServerTableState,
  useServerTable,
  viewStateOf,
} from "@/hooks/use-server-table";
import { useTableLayoutPrefs } from "@/hooks/use-table-layout-prefs";
import { isActiveFilterValue } from "@/lib/data-table";
import { useT } from "@/lib/i18n";
import { Action } from "@/lib/permissions";
import type { AppColumnDef, AppRow } from "@/lib/table-features";
import { toast } from "@/lib/toast";
import type { ExtendedColumnSort } from "@/types/data-table";
import { CellEntityContext, CellSavedContext } from "./cells/use-cell-editable";
import { resolveRowHref, rowClickProps } from "./row-click";
import { rowIdentity } from "./row-identity";
import { useApplyView } from "./use-apply-view";
import { useSyncFiltersOnHistory } from "./use-sync-filters-on-history";
import { useTablePanels, withAllTab } from "./use-table-panels";
import { useTableTrash } from "./use-table-trash";
import { withoutRow } from "./without-row";
import type {
  SavedView,
  SavedViewState,
  TXDataTableData,
  XDataTableAction,
  XDataTableActionRoutes,
  XDataTableProps,
  XDataTableRow,
  XDataTableTab,
} from "./x-data-table-type";
import { XTableViews } from "./x-table-views";

/** Inner table props, where the deferred `data` has already been resolved. */
type XDataTableInnerProps<T extends XDataTableRow> = XDataTableProps<T> & {
  data: TXDataTableData<T>;
};

const LEADING_DESC_REGEX = /^-/u;

/** Filter variants whose value is an array (comma-encoded in the URL). */
const ARRAY_FILTER_VARIANTS = new Set([
  "multiSelect",
  "select",
  "range",
  "dateRange",
]);

/** Order-insensitive string form so a tab's value can match the URL filter. */
function normalizeFilterValue(value: string | string[] | undefined): string {
  if (Array.isArray(value)) {
    return [...value].sort().join(",");
  }
  return value ?? "";
}

/**
 * Dropped rather than hidden: View must not bring back a column that only
 * repeats the tab the user is on.
 */
function columnsForTab<T extends XDataTableRow>(
  columns: AppColumnDef<T>[],
  activeTabFilterId: string | undefined
): AppColumnDef<T>[] {
  return columns.filter(
    (column) =>
      !(column.meta?.hideOnFilteredTab && column.id === activeTabFilterId)
  );
}

type ResolvedRowAction =
  | { kind: "click"; icon: ReactNode; name: string; run: () => void }
  | { kind: "delete"; icon: ReactNode; name: string; url: string }
  | { kind: "link"; icon: ReactNode; name: string; url: string };

/**
 * The single source for a row action's permission gate, per-row visibility,
 * label, icon and target, so the table buttons and the card menu agree.
 */
function resolveRowAction<T extends XDataTableRow>(
  action: XDataTableAction<T>,
  row: T,
  ability: { canUpdate: boolean; canDelete: boolean },
  actionRoutes?: XDataTableActionRoutes<T>
): ResolvedRowAction | null {
  if (
    (action.action === "edit" && !ability.canUpdate) ||
    (action.action === "delete" && !ability.canDelete)
  ) {
    return null;
  }

  // Per-row visibility predicate (e.g. only show "Login as" for rows the
  // current user is allowed to impersonate).
  if (action.show !== undefined && !action.show(row)) {
    return null;
  }

  const preset = BUILT_IN_ACTIONS[action.action];
  const name = action.name || preset?.label || action.action;
  const icon = action.icon || preset?.icon;
  // A custom action has no preset icon; never print its key as text.
  const fallbackIcon = action.action === "custom" ? null : action.action;

  if (action.onClick !== undefined) {
    const { onClick } = action;
    return {
      icon: icon || fallbackIcon,
      kind: "click",
      name,
      run: () => onClick(row),
    };
  }

  const urlFn =
    action.url ??
    (preset
      ? (target: T) =>
          actionRoutes?.[preset.routeKey]?.(target) ??
          `${window.location.pathname}/${rowIdentity(target)}${preset.urlSuffix}`
      : undefined);

  if (!urlFn) {
    return null;
  }

  const url = urlFn(row);

  if (action.action === "delete") {
    return { icon: icon || "Delete", kind: "delete", name, url };
  }

  return { icon: icon || fallbackIcon, kind: "link", name, url };
}

/** One action button in a row's actions cell. */
function RowAction<T extends XDataTableRow>({
  ability,
  action,
  actionRoutes,
  onRequestDelete,
  row,
}: {
  ability: { canUpdate: boolean; canDelete: boolean };
  action: XDataTableAction<T>;
  actionRoutes?: XDataTableActionRoutes<T>;
  onRequestDelete: (url: string, row: T) => void;
  row: T;
}) {
  const resolved = resolveRowAction(action, row, ability, actionRoutes);

  if (!resolved) {
    return null;
  }

  if (resolved.kind === "click") {
    return (
      <ActionTooltip
        label={resolved.name}
        trigger={
          <Button
            className="text-foreground hover:text-foreground/70"
            onClick={resolved.run}
            size="sm"
            variant="ghost"
          />
        }
      >
        {resolved.icon ?? resolved.name}
      </ActionTooltip>
    );
  }

  if (resolved.kind === "delete") {
    return (
      <ActionTooltip
        label={resolved.name}
        trigger={
          <Button
            className="text-red-600 hover:bg-red-50 hover:text-red-800"
            onClick={() => onRequestDelete(resolved.url, row)}
            size="sm"
            variant="ghost"
          />
        }
      >
        {resolved.icon ?? resolved.name}
      </ActionTooltip>
    );
  }

  return (
    <ActionTooltip
      label={resolved.name}
      trigger={
        <Button
          nativeButton={false}
          render={
            <Link
              className="text-foreground hover:text-foreground/70"
              href={resolved.url}
              prefetch
            />
          }
          size="sm"
          variant="ghost"
        />
      }
    >
      {resolved.icon ?? resolved.name}
    </ActionTooltip>
  );
}

/**
 * Picks the row's primary action: the first flagged one that is visible for
 * this row. Everything else, flagged or not, stays with the ordinary actions.
 */
function splitPrimaryAction<T extends XDataTableRow>(
  actions: XDataTableAction<T>[],
  row: T,
  ability: { canUpdate: boolean; canDelete: boolean },
  actionRoutes?: XDataTableActionRoutes<T>
): { primary: ResolvedRowAction | null; rest: XDataTableAction<T>[] } {
  let primary: ResolvedRowAction | null = null;
  const rest: XDataTableAction<T>[] = [];

  for (const action of actions) {
    const resolved: ResolvedRowAction | null =
      primary === null && action.primary === true
        ? resolveRowAction(action, row, ability, actionRoutes)
        : null;

    if (resolved) {
      primary = resolved;
    } else {
      rest.push(action);
    }
  }

  return { primary, rest };
}

/** The row's primary action as a small labelled button; the label is the point, so no tooltip. */
function PrimaryRowAction<T extends XDataTableRow>({
  onRequestDelete,
  resolved,
  row,
}: {
  onRequestDelete: (url: string, row: T) => void;
  resolved: ResolvedRowAction;
  row: T;
}) {
  const className = cn(
    "pointer-coarse:min-h-11",
    resolved.kind === "delete" &&
      "text-red-600 hover:bg-red-50 hover:text-red-800"
  );
  // A string icon is the preset's fallback word, not something to print.
  const icon = typeof resolved.icon === "string" ? null : resolved.icon;
  const content = (
    <>
      {icon}
      {resolved.name}
    </>
  );

  if (resolved.kind === "link") {
    return (
      <Button
        className={className}
        nativeButton={false}
        render={<Link href={resolved.url} prefetch />}
        size="sm"
        variant="outline"
      >
        {content}
      </Button>
    );
  }

  return (
    <Button
      className={className}
      onClick={() =>
        resolved.kind === "delete"
          ? onRequestDelete(resolved.url, row)
          : resolved.run()
      }
      size="sm"
      variant="outline"
    >
      {content}
    </Button>
  );
}

/** The ⋯ menu that stands in for the actions column on a card. */
function RowActionsMenu<T extends XDataTableRow>({
  ability,
  actionRoutes,
  actions,
  label,
  onRequestDelete,
  row,
}: {
  ability: { canUpdate: boolean; canDelete: boolean };
  actionRoutes?: XDataTableActionRoutes<T>;
  actions: XDataTableAction<T>[];
  label: string;
  onRequestDelete: (url: string, row: T) => void;
  row: T;
}) {
  const { primary, rest } = splitPrimaryAction(
    actions,
    row,
    ability,
    actionRoutes
  );
  const items = rest
    .map((action, index) => ({
      key: `${action.action}-${action.name ?? index}`,
      resolved: resolveRowAction(action, row, ability, actionRoutes),
    }))
    .filter(
      (item): item is { key: string; resolved: ResolvedRowAction } =>
        item.resolved !== null
    );

  if (items.length === 0 && !primary) {
    return null;
  }

  const menu =
    items.length === 0 ? null : (
      <DropdownMenu>
        <DropdownMenuTrigger
          render={
            <Button
              aria-label={`Actions for ${label}`}
              size="icon"
              variant="ghost"
            />
          }
        >
          <MoreHorizontal className="h-4 w-4" />
        </DropdownMenuTrigger>
        <DropdownMenuContent align="end">
          {items.map(({ key, resolved }) => {
            if (resolved.kind === "link") {
              return (
                <DropdownMenuItem
                  key={key}
                  render={<Link href={resolved.url} prefetch />}
                >
                  {resolved.icon}
                  {resolved.name}
                </DropdownMenuItem>
              );
            }

            return (
              <DropdownMenuItem
                key={key}
                onClick={() =>
                  resolved.kind === "delete"
                    ? onRequestDelete(resolved.url, row)
                    : resolved.run()
                }
                variant={resolved.kind === "delete" ? "destructive" : undefined}
              >
                {resolved.icon}
                {resolved.name}
              </DropdownMenuItem>
            );
          })}
        </DropdownMenuContent>
      </DropdownMenu>
    );

  if (!primary) {
    return menu;
  }

  return (
    <div className="flex items-center gap-1">
      <PrimaryRowAction
        onRequestDelete={onRequestDelete}
        resolved={primary}
        row={row}
      />
      {menu}
    </div>
  );
}

/** Shared tooltip shell for the row-action buttons. */
function ActionTooltip({
  label,
  trigger,
  children,
}: {
  /** Tooltip text. */
  label: string;
  /** The button element the tooltip is anchored to. */
  trigger: ReactElement;
  /** Trigger content — normally the action's icon. */
  children: ReactNode;
}) {
  // A tooltip is not an accessible name, so an icon-only action needs the label on the button too.
  return (
    <Tooltip>
      <TooltipTrigger aria-label={label} render={trigger}>
        {children}
      </TooltipTrigger>
      <TooltipContent>
        <p>{label}</p>
      </TooltipContent>
    </Tooltip>
  );
}

/**
 * A titled table's heading and buttons: in the page header when the table is
 * the page, above the table otherwise.
 */
function TableHeading({
  buttons,
  inPage,
  lendsTitle,
  slot,
  title,
}: {
  buttons: ReactNode;
  inPage: boolean;
  lendsTitle: boolean;
  slot: HTMLElement | null;
  title?: string;
}) {
  if (lendsTitle && slot) {
    return createPortal(buttons, slot);
  }

  const Heading = inPage ? "h2" : "h1";
  const headerButtons = Boolean(title) && inPage;

  return (
    <div className="flex items-center justify-between">
      <div>
        {title ? (
          <Heading className="mb-3 text-2xl font-bold">{title}</Heading>
        ) : null}
      </div>
      {headerButtons ? (
        slot && createPortal(buttons, slot)
      ) : (
        <div className="mb-3 flex gap-2">{buttons}</div>
      )}
    </div>
  );
}

type TitleButton = NonNullable<
  XDataTableProps<XDataTableRow>["titleButtons"]
>[number];

/** One resolution for the header button and the empty state's, so they never disagree. */
function renderTitleButton(button: TitleButton, canCreate: boolean) {
  if (button.type === "create" && !canCreate) {
    return null;
  }

  const icon =
    button.icon ||
    (button.type === "create" ? <Plus className="h-4 w-4" /> : undefined);

  const label =
    button.label || (button.type === "create" ? "Create" : "Button");

  const link =
    button.link ||
    (button.type === "create" ? `${window.location.pathname}/create` : "");

  const labelEl =
    button.type === "create" || !icon ? (
      label
    ) : (
      <span className="sr-only sm:not-sr-only">{label}</span>
    );

  if (button.onClick) {
    return (
      <Button
        aria-label={label}
        className={button.className}
        key={label}
        onClick={button.onClick}
        size={"default"}
        variant={button.variant}
      >
        {icon && <span className="">{icon}</span>}
        {labelEl}
      </Button>
    );
  }

  return (
    <Link href={link} key={label}>
      <Button
        aria-label={label}
        className={button.className}
        size={"default"}
        variant={button.variant}
      >
        {icon && <span className="">{icon}</span>}
        {labelEl}
      </Button>
    </Link>
  );
}

/**
 * Trash is a tab, so it only counts as "filtered" when a column filter or the
 * search sits on top of it.
 */
export function resolveEmptyKind(
  serverState: ServerTableState,
  inTrash: boolean
): DataTableEmptyKind {
  const hasFilter =
    serverState.search.trim() !== "" ||
    Object.values(serverState.filters).some(isActiveFilterValue);

  if (hasFilter) {
    return "filtered";
  }
  if (inTrash) {
    return "trash";
  }
  return Object.keys(serverState.tab).length > 0 ? "filtered" : "none";
}

function TableEmptyState({
  canCreate,
  inTrash,
  onReset,
  override,
  serverState,
  title,
  titleButtons,
}: {
  canCreate: boolean;
  inTrash: boolean;
  onReset: () => void;
  override?: XDataTableProps<XDataTableRow>["emptyState"];
  serverState: ServerTableState;
  title?: string;
  titleButtons: TitleButton[];
}) {
  const kind = resolveEmptyKind(serverState, inTrash);
  const noun = title?.toLowerCase() ?? "results";
  const createButton = titleButtons.find((button) => button.type === "create");

  if (kind === "filtered") {
    return (
      <DataTableEmpty
        action={
          <Button onClick={onReset} variant="outline">
            Reset filters
          </Button>
        }
        description="Remove a filter or change the search."
        kind={kind}
        title={`No ${noun} match these filters`}
      />
    );
  }

  if (kind === "trash") {
    return (
      <DataTableEmpty
        description="Deleted items appear here until you restore them."
        kind={kind}
        title="Trash is empty"
      />
    );
  }

  const action = createButton && renderTitleButton(createButton, canCreate);

  return (
    <DataTableEmpty
      action={action}
      description={
        override?.description ??
        (action
          ? "Create the first one to get started."
          : "Nothing has been added yet.")
      }
      kind={kind}
      title={override?.title ?? `No ${noun} yet`}
    />
  );
}

function rowsAreSelectable(
  inTrash: boolean,
  actionBarButtonCount: number,
  bulkDestroyUrl?: string
): boolean {
  return !inTrash && (actionBarButtonCount > 0 || Boolean(bulkDestroyUrl));
}

function restorableUrl<T extends XDataTableRow>(
  restoreUrl: ((row: T) => string) | undefined,
  canDelete: boolean
): ((row: T) => string) | undefined {
  return canDelete ? restoreUrl : undefined;
}

const ROW_LABEL_FIELDS = ["name", "title", "label", "email"];

function commonRowLabel(row: unknown): string | undefined {
  const record = row as Record<string, unknown>;

  for (const field of ROW_LABEL_FIELDS) {
    const value = record[field];

    if (typeof value === "string" && value !== "") {
      return value;
    }
  }

  return undefined;
}

/**
 * The strip above the toolbar: the preset filter tabs, then the saved-views
 * control. Renders nothing when the table has neither.
 */
function TabsAndViews({
  currentState,
  onApplyView,
  tabs,
  views,
  viewsKey,
}: {
  currentState: SavedViewState;
  onApplyView: (view: SavedView) => void;
  tabs: React.ComponentProps<typeof DataTableTabs>;
  views: SavedView[] | undefined;
  viewsKey: string | undefined;
}) {
  const hasTabs = tabs.tabs.length > 0;

  if (!hasTabs && viewsKey === undefined) {
    return null;
  }

  return (
    <div className="flex items-center gap-2">
      {hasTabs && <DataTableTabs className="min-w-0" {...tabs} />}
      {viewsKey !== undefined && (
        <XTableViews
          currentState={currentState}
          onApply={onApplyView}
          tableKey={viewsKey}
          views={views}
        />
      )}
    </div>
  );
}

function XDataTableInner<T extends XDataTableRow>({
  data,
  columns,
  filters: initialFilters = [],
  sort: defaultSort,
  routeUrl,
  propKey,
  summary,
  summaryProp,
  actionRoutes,
  actionBarButtons = [],
  actions: baseActions,
  entity,
  tabs = [],
  restoreUrl,
  panels = [],
  title,
  titleButtons = [],
  emptyState,
  enableReorder = false,
  enableColumnResizing = false,
  enableColumnPinning = false,
  reorderUrl,
  onReorder,
  bulkDestroyUrl,
  exportUrl,
  queuedExportKey,
  realtime = false,
  mobileLayout = "cards",
  rowLabel,
}: XDataTableInnerProps<T>) {
  const t = useT();
  const isPhone = useIsMobile(768);
  const layout = mobileLayout === "scroll" || !isPhone ? "table" : "cards";

  const ability = useAbility(entity);
  const pageSlots = useXPageSlots();
  const headerSlot = pageSlots?.actions ?? null;
  const lendsTitle =
    Boolean(title) && headerSlot !== null && Boolean(pageSlots?.takesHeading);
  useXPageHeading({ title }, lendsTitle);

  const [deleteDialogOpen, setDeleteDialogOpen] = React.useState(false);
  const [deleteUrl, setDeleteUrl] = React.useState<string | null>(null);

  // A Trash table can take a delete back, so it deletes at once and the
  // server's flash offers Undo; a hard delete still asks first. Skipping the
  // dialog relies on the controller flashing that Undo action (frontend-tables.md).
  const hasTrash = restoreUrl !== undefined;

  const deleteRows = React.useCallback(
    (
      url: string,
      keys: string[],
      options: Parameters<typeof router.delete>[1]
    ) => {
      if (!propKey) {
        router.delete(url, options);

        return;
      }

      router
        .optimistic<Record<string, TXDataTableData<T>>>((props) => ({
          [propKey]: keys.reduce(withoutRow, props[propKey]),
        }))
        .delete(url, options);
    },
    [propKey]
  );

  const requestDelete = React.useCallback(
    (url: string, row: T) => {
      if (!hasTrash) {
        setDeleteUrl(url);
        setDeleteDialogOpen(true);

        return;
      }

      deleteRows(url, [rowIdentity(row)], {
        onError: () => toast.error("Failed to delete the item"),
        preserveScroll: true,
        preserveState: true,
      });
    },
    [hasTrash, deleteRows]
  );

  const [actionDialogOpen, setActionDialogOpen] = React.useState(false);
  const [actionDialogData, setActionDialogData] = React.useState<{
    button: (typeof actionBarButtons)[0];
    selectedRows: T[];
  } | null>(null);

  const only = React.useMemo(
    // Without a `propKey` the rows' prop is unknown, so every visit stays a full reload.
    () =>
      propKey
        ? [propKey, summaryProp].filter((key): key is string => Boolean(key))
        : [],
    [propKey, summaryProp]
  );

  const broadcastTimeoutRef = React.useRef<ReturnType<
    typeof setTimeout
  > | null>(null);

  React.useEffect(
    () => () => {
      if (broadcastTimeoutRef.current !== null) {
        clearTimeout(broadcastTimeoutRef.current);
      }
    },
    []
  );

  // Any lifecycle event on the entity, or an inline cell save, means the
  // current page of rows, its tab counts and its summary may be stale. Reload
  // only this table's deferred props, so the visit reruns the controller with
  // the live filters/sort/page rather than patching rows from the payload.
  const refreshTable = React.useCallback(() => {
    if (!propKey) {
      return;
    }
    if (broadcastTimeoutRef.current !== null) {
      clearTimeout(broadcastTimeoutRef.current);
    }
    broadcastTimeoutRef.current = setTimeout(() => {
      router.reload({ only });
    }, 400);
  }, [only, propKey]);

  const {
    applyState,
    setPage,
    setPerPage,
    setSort,
    setFilters,
    setSearch,
    setTab,
    state: serverState,
  } = useServerTable({
    only,
    routeUrl,
  });

  const filterTabs = React.useMemo<XDataTableTab[]>(
    () => (tabs.length === 0 ? [] : withAllTab(tabs)),
    [tabs]
  );

  const trash = useTableTrash<T>({
    restoreUrl: restorableUrl(restoreUrl, ability.canDelete),
    serverTab: serverState.tab,
    tabs: filterTabs,
  });
  const { inTrash } = trash;
  const actions = trash.actions ?? baseActions;

  const isSelectable = rowsAreSelectable(
    inTrash,
    actionBarButtons.length,
    bulkDestroyUrl
  );
  const pageUrl = usePage().url;

  const { rows: initRows, meta, state } = data;
  const { currentPage, perPage, lastPage } = meta;

  // Local copy of rows so drag-and-drop reordering reflects immediately
  // (optimistic) before the server persists the new order.
  const [rows, setRows] = React.useState<T[]>(initRows);
  React.useEffect(() => setRows(initRows), [initRows]);

  // Persistence for drag-and-drop ordering is owned by the table: callers only
  // pass `reorderUrl`. A custom `onReorder` callback can still override it.
  const reorder = useHttp<{ ids: (string | number)[] }, { ok: boolean }>(
    "post",
    reorderUrl ?? "",
    { ids: [] }
  );

  const handleReorder = React.useCallback(
    (orderedIds: string[]) => {
      setRows((prev) => {
        // Key by the same identity `getRowId` uses (uuid, falling back to id) so
        // the uuid-based `orderedIds` from the drag match; otherwise every lookup
        // misses and the optimistic list collapses to empty.
        const byId = new Map(prev.map((row) => [rowIdentity(row), row]));
        return orderedIds
          .map((id) => byId.get(id))
          .filter((row): row is T => row !== undefined);
      });

      if (onReorder) {
        onReorder(orderedIds);
        return;
      }

      if (reorderUrl) {
        const postOrder = (ids: string[]) => {
          reorder.setData("ids", ids);
          reorder.post(reorderUrl, {
            onError: () =>
              toast.error("Failed to save the new order", {
                action: { label: "Retry", onClick: () => postOrder(ids) },
              }),
          });
        };

        postOrder(orderedIds);
      }
    },
    [onReorder, reorderUrl, reorder]
  );

  // Seed sorting from the server state (`"-id"` -> [{ id:"id", desc:true }]),
  // falling back to the optional `sort` prop when the server has no sort.
  const seededSorting = React.useMemo<ExtendedColumnSort<T>[]>(() => {
    if (state.sort) {
      const desc = state.sort.startsWith("-");
      return [
        {
          desc,
          id: state.sort.replace(LEADING_DESC_REGEX, "") as Extract<
            keyof T,
            string
          >,
        },
      ];
    }
    if (defaultSort) {
      return [
        {
          desc: defaultSort.desc,
          id: defaultSort.id as Extract<keyof T, string>,
        },
      ];
    }
    return [];
  }, [state.sort, defaultSort]);

  // Seed column filters from the server state map, merged with any initial
  // `filters` prop. `filter.search` backs the global filter and is excluded.
  const seededColumnFilters = React.useMemo<ColumnFiltersState>(() => {
    const variantById = new Map(
      columns.map((column) => [column.id, column.meta?.variant])
    );

    const fromState = Object.entries(state.filter)
      .filter(([id]) => id !== "search")
      .map(([id, value]) => {
        // Array-valued filters (multiSelect/select/range/dateRange) arrive as a
        // comma string from the URL; coerce back to an array so the faceted /
        // slider / date filters render their selection on refresh.
        const variant = variantById.get(id);
        const needsArray = ARRAY_FILTER_VARIANTS.has(variant ?? "");
        if (!(needsArray && !Array.isArray(value))) {
          return { id, value };
        }
        // Keep empty slots for open-ended ranges (e.g. "10," → ["10", ""]).
        const parts = String(value).split(",");
        // The slider needs numbers; other variants keep their string tokens.
        const coerced =
          variant === "range" ? parts.map((part) => Number(part)) : parts;
        return { id, value: coerced };
      });

    return [...initialFilters, ...fromState];
  }, [state.filter, initialFilters, columns]);

  const defaultHiddenColumns = React.useMemo<ColumnVisibilityState>(
    () =>
      Object.fromEntries(
        columns
          .filter((column) => column.meta?.defaultHidden)
          .map((column) => [
            column.id ??
              String((column as { accessorKey?: unknown }).accessorKey),
            false,
          ])
      ),
    [columns]
  );

  const seededGlobalFilter = React.useMemo<string>(() => {
    const value = state.filter.search;
    return typeof value === "string" ? value : "";
  }, [state.filter.search]);

  const processedColumns = React.useMemo(() => {
    const checkboxColumn: AppColumnDef<T> | null = isSelectable
      ? {
          cell: ({ row }) => (
            <label className="flex items-center justify-start pointer-coarse:p-3.5">
              <Checkbox
                aria-label="Select row"
                checked={row.getIsSelected()}
                onCheckedChange={(value) => row.toggleSelected(!!value)}
              />
            </label>
          ),
          enableColumnFilter: false,
          enableHiding: false,
          enablePinning: false,
          enableResizing: false,
          enableSorting: false,
          header: ({ table: tableData }) => (
            <label className="flex items-center justify-start pointer-coarse:p-3.5">
              <Checkbox
                aria-label="Select all"
                checked={tableData.getIsAllPageRowsSelected()}
                indeterminate={
                  tableData.getIsSomePageRowsSelected() &&
                  !tableData.getIsAllPageRowsSelected()
                }
                onCheckedChange={(value) =>
                  tableData.toggleAllPageRowsSelected(!!value)
                }
              />
            </label>
          ),
          id: "select",
          size: 20,
        }
      : null;

    const processedUserColumns = columns.map((column) => {
      const col = column as AppColumnDef<T> & {
        accessorKey?: string;
      };
      const originalHeader = col.header;

      // Derive the meta rather than assigning into `col`: callers usually
      // declare their column arrays at module scope, so mutating here would
      // leak across mounts.
      const derivedMeta =
        typeof originalHeader === "string" && !col.meta?.label
          ? { ...col.meta, label: originalHeader }
          : col.meta;

      if (typeof originalHeader === "function") {
        return {
          ...col,
          enableSorting: false,
          meta: derivedMeta,
        };
      }

      // Manual drag-reorder owns the row order, so column sorting is disabled
      // while it's enabled (sorting would fight the persisted position order).
      const shouldEnableSorting =
        !enableReorder &&
        (col.enableSorting === true || Boolean(col.meta?.sortIds?.length));

      return {
        ...col,
        accessorKey: col.accessorKey || col.id,
        enableColumnFilter: col.enableColumnFilter ?? false,
        enableSorting: shouldEnableSorting,

        // biome-ignore lint/suspicious/noExplicitAny: Will be addressed later
        header: ({ column: c }: any) => {
          const colTitle =
            typeof originalHeader === "string" ? originalHeader : c.id;

          return <DataTableColumnHeader column={c} title={colTitle} />;
        },
        meta: derivedMeta,
      };
    });

    const actionsColumn = actions
      ? ({
          cell: ({ row }: { row: { original: T } }) => {
            const { primary, rest } = splitPrimaryAction(
              actions,
              row.original,
              ability,
              actionRoutes
            );

            return (
              <TooltipProvider>
                <div className="flex items-center gap-2">
                  {primary ? (
                    <PrimaryRowAction
                      onRequestDelete={requestDelete}
                      resolved={primary}
                      row={row.original}
                    />
                  ) : null}
                  {rest.map((action) => (
                    <RowAction
                      ability={ability}
                      action={action}
                      actionRoutes={actionRoutes}
                      key={action.action + action.name}
                      onRequestDelete={requestDelete}
                      row={row.original}
                    />
                  ))}
                </div>
              </TooltipProvider>
            );
          },
          enableColumnFilter: false,
          enablePinning: false,
          enableResizing: false,
          enableSorting: false,
          header: "Actions",
          id: "actions",
        } as AppColumnDef<T>)
      : null;

    return [checkboxColumn, ...processedUserColumns, actionsColumn].filter(
      (column): column is AppColumnDef<T> => Boolean(column)
    );
  }, [
    columns,
    isSelectable,
    enableReorder,
    actions,
    actionRoutes?.edit,
    actionRoutes?.destroy,
    actionRoutes?.view,
    ability.canDelete,
    ability.canUpdate,
    actionRoutes,
    ability,
    requestDelete,
  ]);

  const onPaginationChange = React.useCallback(
    (updater: Updater<PaginationState>) => {
      const current: PaginationState = {
        pageIndex: currentPage - 1,
        pageSize: perPage,
      };
      const next = typeof updater === "function" ? updater(current) : updater;
      if (next.pageSize === current.pageSize) {
        setPage(next.pageIndex + 1);
      } else {
        setPerPage(next.pageSize);
      }
    },
    [currentPage, perPage, setPage, setPerPage]
  );

  const onSortingChange = React.useCallback(
    (updater: Updater<SortingState>) => {
      const next =
        typeof updater === "function" ? updater(seededSorting) : updater;
      setSort(
        next[0] ? { desc: next[0].desc, id: String(next[0].id) } : undefined
      );
    },
    [seededSorting, setSort]
  );

  // Columns the preset tabs drive. The server folds `tab[col]` over
  // `filter[col]`, so a tab and a column filter on one of these ids must never
  // both be live: whichever the user touched last wins and the other is cleared.
  const tabFilterIds = React.useMemo(
    () =>
      new Set(
        trash.tabs.flatMap((preset) =>
          preset.filter ? [preset.filter.id] : []
        )
      ),
    [trash.tabs]
  );

  const onFilterChange = React.useCallback(
    (updater: Updater<ColumnFiltersState>) => {
      const next =
        typeof updater === "function" ? updater(seededColumnFilters) : updater;

      // Send the complete filter set in a single request. `next` already holds
      // every active column filter, so building the full map (and one visit)
      // avoids the race where per-filter visits clobber each other.
      const filters: Record<string, string | string[]> = {};
      for (const f of next) {
        filters[String(f.id)] = f.value as string | string[];
      }
      setFilters(filters);

      // Changing a column filter on a tab-driven column drops that tab, in the
      // same visit, so the filter-less tab highlights and the rows follow the
      // filter instead of the (server-side winning) tab.
      const overridden = Object.keys(serverState.tab).filter(
        (id) =>
          tabFilterIds.has(id) &&
          normalizeFilterValue(filters[id]) !==
            normalizeFilterValue(serverState.filters[id])
      );
      if (overridden.length > 0) {
        setTab(
          Object.fromEntries(
            Object.entries(serverState.tab).filter(
              ([id]) => !overridden.includes(id)
            )
          )
        );
      }
    },
    [
      seededColumnFilters,
      serverState.filters,
      serverState.tab,
      setFilters,
      setTab,
      tabFilterIds,
    ]
  );

  const onGlobalFilterChange = React.useCallback(
    (updater: Updater<string>) => {
      const next =
        typeof updater === "function" ? updater(seededGlobalFilter) : updater;
      setSearch(String(next ?? ""));
    },
    [seededGlobalFilter, setSearch]
  );

  // Preset filter tabs (All / Active / Inactive, ...). Tabs live in their own
  // `tab[...]` query param (not `filter[...]`), so they filter the data without
  // inflating the toolbar's active-filter count or showing a filter chip.
  // The active tab is derived from the live URL so refreshes / shared links
  // restore the selection.
  //
  // The filter-less "All" tab is added automatically so callers only pass the
  // real filters; passing your own filter-less tab (e.g. a custom label) opts
  // out of the auto-prepend.
  const {
    activePanel,
    activeTabValue: panelTabValue,
    onTabChange: onPanelTabChange,
    tabs: resolvedTabs,
  } = useTablePanels({
    only,
    panels,
    routeUrl,
    tabs: trash.tabs,
    url: pageUrl,
  });

  const hasTabs = resolvedTabs.length > 0;

  const filterTabValue = React.useMemo(() => {
    if (!hasTabs) {
      return "";
    }
    const currentTab = serverState.tab;
    const matchIndex = resolvedTabs.findIndex(
      (tab) =>
        tab.filter &&
        normalizeFilterValue(currentTab[tab.filter.id]) ===
          normalizeFilterValue(tab.filter.value)
    );
    if (matchIndex !== -1) {
      return String(matchIndex);
    }
    // Nothing selected → the filter-less ("All") tab is active.
    const allIndex = resolvedTabs.findIndex((tab) => !tab.filter);
    return allIndex === -1 ? "" : String(allIndex);
  }, [hasTabs, resolvedTabs, serverState.tab]);

  const activeTabValue = panelTabValue ?? filterTabValue;

  const applyFilterTab = React.useCallback(
    (value: string) => {
      const tab = resolvedTabs[Number(value)];
      if (!tab) {
        return;
      }
      // Replace the whole tab selection (tabs are one mutually-exclusive group):
      // the chosen tab's filter, or an empty map for the "All" tab. One visit,
      // resets to the first page; search is untouched. The server lets the
      // tab win over a column filter on the same column, so such a filter would
      // only linger as a stale chip; it is dropped too.
      const kept = Object.fromEntries(
        Object.entries(serverState.filters).filter(
          ([id]) => !tabFilterIds.has(id)
        )
      );
      if (
        Object.keys(kept).length !== Object.keys(serverState.filters).length
      ) {
        setFilters(kept);
      }
      setTab(tab.filter ? { [tab.filter.id]: tab.filter.value } : {});
    },
    [resolvedTabs, serverState.filters, setFilters, setTab, tabFilterIds]
  );

  const onTabChange = React.useCallback(
    (value: string) => onPanelTabChange(value, applyFilterTab),
    [applyFilterTab, onPanelTabChange]
  );

  const tableColumns = React.useMemo(
    () =>
      columnsForTab(
        processedColumns,
        activePanel
          ? undefined
          : resolvedTabs[Number(filterTabValue)]?.filter?.id
      ),
    [processedColumns, activePanel, resolvedTabs, filterTabValue]
  );

  const getRowLabel = React.useCallback(
    (row: AppRow<T>) =>
      rowLabel?.(row.original) ??
      rowTitleText(row) ??
      commonRowLabel(row.original) ??
      "row",
    [rowLabel]
  );

  // A row is a link to its own record whenever the table declares a view
  // target, or an edit target the user may use, so the whole row does what
  // that action does. Tables with no detail page (dialog-based CRUD,
  // read-only logs) get no handler at all.
  const getRowProps = React.useCallback(
    (row: AppRow<T>) => {
      const href = resolveRowHref({
        actionRoutes,
        actions,
        canUpdate: ability.canUpdate,
        // The same identity `getRowId` uses: models exposed in URLs bind by
        // uuid, so an id here builds a link that resolves to nothing.
        identity: rowIdentity(row.original),
        row: row.original,
      });

      return href && !inTrash ? rowClickProps(href) : {};
    },
    [ability.canUpdate, actionRoutes, actions, inTrash]
  );

  const layoutPrefs = useTableLayoutPrefs(routeUrl, columns);
  const columnVisibility = React.useMemo<ColumnVisibilityState>(
    () => ({ ...defaultHiddenColumns, ...layoutPrefs.columnVisibility }),
    [defaultHiddenColumns, layoutPrefs.columnVisibility]
  );

  const { syncFilters, table } = useDataTable({
    columns: tableColumns,
    columnVisibility,
    data: rows,
    enableColumnPinning,
    enableColumnResizing,
    // Prefer the public uuid as the row identity (used for selection + the
    // reorder payload) so raw primary keys never leave the client.
    getRowId: (row) => rowIdentity(row),
    initialState: {
      columnFilters: seededColumnFilters,
      // Keep the selection and actions columns docked to the edges so they stay
      // visible while the middle columns scroll under pinning/resizing.
      columnPinning: {
        end: actions ? ["actions"] : [],
        start: isSelectable ? ["select"] : [],
      },
      globalFilter: seededGlobalFilter,
      pagination: {
        pageIndex: currentPage - 1,
        pageSize: perPage,
      },
      sorting: seededSorting,
    },
    onColumnVisibilityChange: layoutPrefs.setColumnVisibility,
    onFilterChange,
    onGlobalFilterChange,
    onPaginationChange,
    onSortingChange,
    pageCount: lastPage,
  });

  const applyView = useApplyView({
    applyState,
    applyViewState: layoutPrefs.applyViewState,
    seeded: {
      columnFilters: seededColumnFilters,
      globalFilter: seededGlobalFilter,
    },
    syncFilters,
  });

  useSyncFiltersOnHistory({
    seeded: {
      columnFilters: seededColumnFilters,
      globalFilter: seededGlobalFilter,
    },
    syncFilters,
    url: pageUrl,
  });

  // Bulk-delete the selected rows by their public route key (uuid), then let the
  // server redirect back (`back()`) so the deferred table prop reloads.
  const handleBulkDestroy = React.useCallback(
    (selectedRows: T[]) => {
      if (!bulkDestroyUrl) {
        return;
      }
      const ids = selectedRows.map((row) => rowIdentity(row));
      const destroy = () => {
        deleteRows(bulkDestroyUrl, ids, {
          data: { ids },
          onError: () =>
            toast.error("Failed to delete the selected items", {
              action: { label: "Retry", onClick: destroy },
            }),
          onSuccess: () => table.toggleAllPageRowsSelected(false),
          preserveScroll: true,
        });
      };

      destroy();
    },
    [bulkDestroyUrl, deleteRows, table]
  );

  // A `bulkDestroyUrl` gives pages a ready-made, confirmed Delete action without
  // wiring `onAction`; custom `actionBarButtons` still render alongside it.
  const resolvedActionBarButtons = React.useMemo(() => {
    if (!bulkDestroyUrl) {
      return actionBarButtons;
    }
    const deleteButton: (typeof actionBarButtons)[number] = {
      dialog: {
        actionLabel: "Yes, delete",
        cancelLabel: "Cancel",
        description:
          "This action cannot be undone. The selected rows will be permanently deleted.",
        title: "Delete selected?",
      },
      icon: <Trash2 className="h-4 w-4" />,
      label: "Delete",
      onAction: handleBulkDestroy,
      permission: entity ? { action: Action.Delete, entity } : undefined,
      type: hasTrash ? "custom" : "dialog",
      variant: "destructive",
    };
    return [deleteButton, ...actionBarButtons];
  }, [bulkDestroyUrl, actionBarButtons, entity, handleBulkDestroy, hasTrash]);

  // Calculate active filter count from the seeded column filters.
  const activeFilterCount = React.useMemo(
    () =>
      seededColumnFilters.filter((filter) => isActiveFilterValue(filter.value))
        .length,
    [seededColumnFilters]
  );

  // Read live so the memo below rebuilds when the selection changes; otherwise
  // the memoized element (deps only on the stable `table` ref) stays frozen at
  // its first render and the selection indicator never appears.
  const selectedCount = table.getFilteredSelectedRowModel().rows.length;

  const actionBar = useMemo(() => {
    if (resolvedActionBarButtons.length === 0) {
      return;
    }
    return (
      <DataTableActionBar
        className="bg-background/95 supports-backdrop-filter:bg-background/40 rounded-xl backdrop-blur-lg transition-transform duration-200 hover:scale-105"
        table={table}
      >
        <TooltipProvider>
          <div className="flex items-center gap-2">
            {selectedCount > 0 && (
              <>
                <Tooltip>
                  <TooltipTrigger
                    render={
                      <Button
                        aria-label="Clear selection"
                        onClick={() => table.toggleAllPageRowsSelected(false)}
                        size="icon"
                        variant="outline"
                      />
                    }
                  >
                    <X className="h-4 w-4" />
                  </TooltipTrigger>
                  <TooltipContent>
                    <p>Clear Selection</p>
                  </TooltipContent>
                </Tooltip>

                <Separator className="h-6!" orientation="vertical" />

                <span className="text-foreground text-sm font-medium">
                  {selectedCount} Items Selected
                </span>

                <Separator className="h-6!" orientation="vertical" />
              </>
            )}
          </div>

          {resolvedActionBarButtons.map((button) => {
            if (
              button.permission &&
              !ability.can(button.permission.action, button.permission.entity)
            ) {
              return null;
            }

            const run = () => {
              const selected = table
                .getFilteredSelectedRowModel()
                .rows.map((r) => r.original);
              if (button.type === "dialog") {
                setActionDialogData({
                  button,
                  selectedRows: selected,
                });
                setActionDialogOpen(true);
              } else {
                button.onAction(selected);
              }
            };

            return (
              <Tooltip key={button.label}>
                <TooltipTrigger
                  render={
                    <Button
                      aria-label={button.label}
                      className={button.className}
                      onClick={run}
                      size="icon"
                      variant={button.variant}
                    />
                  }
                >
                  {button.icon}
                </TooltipTrigger>
                <TooltipContent>
                  <p>{button.label}</p>
                </TooltipContent>
              </Tooltip>
            );
          })}
        </TooltipProvider>
      </DataTableActionBar>
    );
  }, [table, resolvedActionBarButtons, ability, selectedCount]);

  const headerButtons = (
    <>
      {exportUrl && ability.canRead && (
        <DropdownMenu>
          <DropdownMenuTrigger
            render={
              <Button aria-label="Export" size="default" variant="outline" />
            }
          >
            <Download className="size-4" />
            <span className="sr-only md:not-sr-only">Export</span>
          </DropdownMenuTrigger>
          <DropdownMenuContent align="end">
            <DropdownMenuItem
              onClick={() => {
                // Read the live query string so the download matches the
                // current filters/sort; a native navigation downloads the file.
                const params = new URLSearchParams(window.location.search);
                params.set("format", "csv");
                window.location.href = `${exportUrl}?${params.toString()}`;
              }}
            >
              CSV
            </DropdownMenuItem>
            <DropdownMenuItem
              onClick={() => {
                const params = new URLSearchParams(window.location.search);
                params.set("format", "xlsx");
                window.location.href = `${exportUrl}?${params.toString()}`;
              }}
            >
              Excel
            </DropdownMenuItem>
            {queuedExportKey && (
              <>
                <DropdownMenuSeparator />
                {[
                  { format: "csv", label: t("ui.exports.background_csv") },
                  { format: "xlsx", label: t("ui.exports.background_xlsx") },
                ].map(({ format, label }) => (
                  <DropdownMenuItem
                    key={format}
                    onClick={() =>
                      router.post(
                        storeExport.url(),
                        {
                          format,
                          key: queuedExportKey,
                          query: window.location.search.slice(1),
                        },
                        { preserveScroll: true, preserveState: true }
                      )
                    }
                  >
                    {label}
                  </DropdownMenuItem>
                ))}
              </>
            )}
          </DropdownMenuContent>
        </DropdownMenu>
      )}
      {titleButtons.map((button) =>
        renderTitleButton(button, ability.canCreate)
      )}
    </>
  );

  const resetFilters = () => {
    setFilters({});
    setSearch("");
    // Trash is a tab: resetting filters must leave the user in it.
    if (!inTrash) {
      setTab({});
    }
  };

  const emptyNode = (
    <TableEmptyState
      canCreate={ability.canCreate}
      inTrash={inTrash}
      onReset={resetFilters}
      override={emptyState}
      serverState={serverState}
      title={title}
      titleButtons={titleButtons}
    />
  );

  return (
    <CellEntityContext.Provider value={entity}>
      <CellSavedContext.Provider value={refreshTable}>
        <div className="w-full">
          {realtime && entity && propKey && (
            <EntityChannelListener entity={entity} onEvent={refreshTable} />
          )}
          <TableHeading
            buttons={headerButtons}
            inPage={pageSlots !== null}
            lendsTitle={lendsTitle}
            slot={headerSlot}
            title={title}
          />

          {activePanel ? (
            <div className="space-y-4">
              <DataTableTabs
                onValueChange={onTabChange}
                tabs={resolvedTabs}
                value={activeTabValue}
              />
              {activePanel.content}
            </div>
          ) : (
            <DataTable
              actionBar={actionBar}
              cardFields={layoutPrefs.cardFields}
              emptyState={emptyNode}
              // Reordering PATCHes a position, so it needs the update permission —
              // otherwise the row drags, then the request 403s and snaps back.
              enableReorder={enableReorder && ability.canUpdate && !inTrash}
              getRowLabel={getRowLabel}
              getRowProps={getRowProps}
              isSelectable={isSelectable}
              layout={layout}
              onReorder={handleReorder}
              renderRowActions={
                actions
                  ? (row) => (
                      <RowActionsMenu
                        ability={ability}
                        actionRoutes={actionRoutes}
                        actions={actions}
                        label={getRowLabel(row)}
                        onRequestDelete={requestDelete}
                        row={row.original}
                      />
                    )
                  : undefined
              }
              table={table}
              totalCount={data.meta.total}
            >
              <TabsAndViews
                currentState={{
                  ...viewStateOf(serverState),
                  cardFields: layoutPrefs.cardFields,
                  columns: layoutPrefs.columnVisibility,
                }}
                onApplyView={applyView}
                tabs={{
                  onValueChange: onTabChange,
                  tabs: resolvedTabs,
                  value: activeTabValue,
                }}
                views={data.views}
                viewsKey={data.viewsKey}
              />
              <DataTableToolbar
                activeFilterCount={activeFilterCount}
                propKey={propKey}
                routeUrl={routeUrl}
                table={table}
              >
                <DataTableViewOptions
                  cardFields={layoutPrefs.cardFields}
                  layout={layout}
                  onCardFieldsChange={layoutPrefs.setCardFields}
                  table={table}
                />
              </DataTableToolbar>
              {summary}
            </DataTable>
          )}

          <Dialog onOpenChange={setDeleteDialogOpen} open={deleteDialogOpen}>
            <DialogContent>
              <DialogHeader>
                <DialogTitle>Confirm Deletion</DialogTitle>
                <DialogDescription>
                  {/* No nested <p>: Base UI renders DialogDescription as a <p>
                    itself, and an HTML parser would split this out of the
                    element aria-describedby points at. */}
                  Are you sure you want to delete this item?{" "}
                  <strong>This action cannot be undone.</strong>
                </DialogDescription>
              </DialogHeader>
              <DialogFooter>
                <Button
                  onClick={() => setDeleteDialogOpen(false)}
                  variant="outline"
                >
                  Cancel
                </Button>
                <Button
                  onClick={() => {
                    if (deleteUrl) {
                      router.visit(deleteUrl, { method: "delete" });
                    }
                    setDeleteDialogOpen(false);
                  }}
                  variant="destructive"
                >
                  Delete
                </Button>
              </DialogFooter>
            </DialogContent>
          </Dialog>

          <Dialog onOpenChange={setActionDialogOpen} open={actionDialogOpen}>
            <DialogContent>
              <DialogHeader>
                <DialogTitle>
                  {actionDialogData?.button.dialog?.title ?? "Confirm Action"}
                </DialogTitle>
                <DialogDescription>
                  {actionDialogData?.button.dialog?.description ??
                    "Are you sure you want to proceed with this action?"}
                </DialogDescription>
              </DialogHeader>
              <DialogFooter>
                <Button
                  onClick={() => setActionDialogOpen(false)}
                  variant="outline"
                >
                  {actionDialogData?.button.dialog?.cancelLabel || "Cancel"}
                </Button>
                <Button
                  onClick={() => {
                    if (actionDialogData) {
                      actionDialogData.button.onAction(
                        actionDialogData.selectedRows
                      );
                      setActionDialogOpen(false);
                    }
                  }}
                >
                  {actionDialogData?.button.dialog?.actionLabel || "Confirm"}
                </Button>
              </DialogFooter>
            </DialogContent>
          </Dialog>
        </div>
      </CellSavedContext.Provider>
    </CellEntityContext.Provider>
  );
}

/** Reads the resolved deferred prop from the page and renders the table. */
function ResolvedXDataTable<T extends XDataTableRow>(
  props: XDataTableProps<T> & { propKey: string }
) {
  const page = usePage();
  const data = page.props[props.propKey] as TXDataTableData<T> | undefined;

  if (!data) {
    return null;
  }

  return <XDataTableInner {...props} data={data} />;
}

/**
 * Defaults for the three built-in row actions. Anything else is a custom action
 * and must supply its own `name`/`icon`/`url`.
 */
const BUILT_IN_ACTIONS: Record<
  string,
  {
    label: string;
    icon: ReactNode;
    routeKey: "view" | "edit" | "destroy";
    urlSuffix: string;
  }
> = {
  delete: {
    icon: <Trash2 className="h-4 w-4" />,
    label: "Delete",
    routeKey: "destroy",
    urlSuffix: "",
  },
  edit: {
    icon: <Edit className="h-4 w-4" />,
    label: "Edit",
    routeKey: "edit",
    urlSuffix: "/edit",
  },
  view: {
    icon: <Eye className="h-4 w-4" />,
    label: "View",
    routeKey: "view",
    urlSuffix: "",
  },
};

/**
 * With a `propKey` (an Inertia deferred prop) and no resolved `data`, this owns
 * the deferred loading and skeleton itself; passing resolved `data` bypasses that.
 */
export function XDataTable<T extends XDataTableRow>(props: XDataTableProps<T>) {
  const { data, propKey, columns, mobileLayout = "cards" } = props;
  const isPhone = useIsMobile(768);

  // A `propKey` means the prop is deferred, so always drive it through
  // `XDeferred` for the skeleton → data crossfade — even if the page also
  // passes the resolved prop as `data` (keying off `data === undefined` would
  // then swap `XDeferred` out on arrival and kill the animation).
  if (propKey) {
    return (
      <XDeferred
        data={propKey}
        fallback={
          <DataTableSkeleton
            columnCount={columns.length}
            layout={mobileLayout === "cards" && isPhone ? "cards" : "table"}
            rowCount={10}
          />
        }
      >
        <ResolvedXDataTable {...props} propKey={propKey} />
      </XDeferred>
    );
  }

  if (!data) {
    return null;
  }

  return <XDataTableInner {...props} data={data} />;
}
