"use client";

import { usePage } from "@inertiajs/react";
import type {
  ColumnFiltersState,
  ColumnVisibilityState,
  PaginationState,
  RowData,
  SortingState,
  Updater,
} from "@tanstack/react-table";
import React from "react";
import { useDirection } from "@/components/shadcn/ui/direction";
import { DataTableColumnHeader } from "@/components/vendor/data-table/data-table-column-header";
import {
  type AppTableOptions,
  type AppTableState,
  selectAppTableState,
  useAppTable,
} from "@/lib/table-features";
import type { SharedData } from "@/types";
import type { ExtendedColumnSort } from "@/types/data-table";

export interface UseDataTableProps<TData extends RowData>
  extends Omit<
      AppTableOptions<TData>,
      | "state"
      | "pageCount"
      | "features"
      | "manualFiltering"
      | "manualPagination"
      | "manualSorting"
    >,
    Required<Pick<AppTableOptions<TData>, "pageCount">> {
  /**
   * Controls column visibility from outside (a persisted preference). Left out,
   * the table owns it, seeded from `initialState`.
   */
  columnVisibility?: ColumnVisibilityState;
  initialState?: Omit<Partial<AppTableState>, "sorting"> & {
    sorting?: ExtendedColumnSort<TData>[];
  };
  onFilterChange?: (updater: Updater<ColumnFiltersState>) => void;
  onGlobalFilterChange?: (updater: Updater<string>) => void;
  onPaginationChange?: (updater: Updater<PaginationState>) => void;
  onSortingChange?: (updater: Updater<SortingState>) => void;
}

/**
 * Only the slices that have to travel to the server are mirrored in React.
 * Selection, visibility, pinning and sizing are owned by the table itself
 * (seeded from `initialState`), so toggling them no longer re-renders the page
 * that renders the table.
 */
type DataTableState<TData extends RowData> = {
  page: number;
  perPage: number;
  sorting: ExtendedColumnSort<TData>[];
  columnFilters: ColumnFiltersState;
  globalFilter: string;
};

type DataTableAction<TData extends RowData> =
  | { type: "SET_PAGINATION"; payload: { page: number; perPage: number } }
  | { type: "SET_SORTING"; payload: ExtendedColumnSort<TData>[] }
  | { type: "SET_COLUMN_FILTERS"; payload: ColumnFiltersState }
  | { type: "SET_GLOBAL_FILTER"; payload: string }
  | {
      type: "SYNC_FILTERS";
      payload: { columnFilters: ColumnFiltersState; globalFilter: string };
    }
  | {
      type: "SYNC";
      payload: {
        page: number;
        perPage: number;
        sorting: ExtendedColumnSort<TData>[];
      };
    };

function tableReducer<TData extends RowData>(
  state: DataTableState<TData>,
  action: DataTableAction<TData>
): DataTableState<TData> {
  switch (action.type) {
    case "SET_PAGINATION":
      return {
        ...state,
        page: action.payload.page,
        perPage: action.payload.perPage,
      };
    case "SET_SORTING":
      return { ...state, page: 1, sorting: action.payload };
    case "SET_COLUMN_FILTERS":
      return { ...state, columnFilters: action.payload, page: 1 };
    case "SET_GLOBAL_FILTER":
      return { ...state, globalFilter: action.payload, page: 1 };
    case "SYNC_FILTERS":
      return { ...state, ...action.payload };
    case "SYNC":
      return {
        ...state,
        page: action.payload.page,
        perPage: action.payload.perPage,
        sorting: action.payload.sorting,
      };
    default:
      return state;
  }
}

export function useDataTable<TData extends RowData>(
  props: UseDataTableProps<TData>
) {
  const {
    columns,
    columnVisibility,
    pageCount = -1,
    initialState,
    onFilterChange: customOnFilterChange,
    onGlobalFilterChange: customOnGlobalFilterChange,
    onSortingChange: customOnSortingChange,
    onPaginationChange: customOnPaginationChange,
    ...tableProps
  } = props;

  const { datatable } = usePage<SharedData>().props;

  const initialTableState: DataTableState<TData> = {
    columnFilters: initialState?.columnFilters ?? [],
    globalFilter: initialState?.globalFilter ?? "",
    page: initialState?.pagination?.pageIndex
      ? initialState.pagination.pageIndex + 1
      : 1,
    perPage: initialState?.pagination?.pageSize ?? datatable?.perPage ?? 10,
    sorting: initialState?.sorting ?? [],
  };

  const [state, dispatch] = React.useReducer(
    tableReducer<TData>,
    initialTableState
  );

  const serverPage =
    initialState?.pagination?.pageIndex === undefined
      ? 1
      : initialState.pagination.pageIndex + 1;
  const serverPerPage =
    initialState?.pagination?.pageSize ?? datatable?.perPage ?? 10;
  const serverSortingKey = JSON.stringify(initialState?.sorting ?? []);

  React.useEffect(() => {
    dispatch({
      payload: {
        page: serverPage,
        perPage: serverPerPage,
        sorting: JSON.parse(serverSortingKey) as ExtendedColumnSort<TData>[],
      },
      type: "SYNC",
    });
  }, [serverPage, serverPerPage, serverSortingKey]);

  const pagination: PaginationState = React.useMemo(
    () => ({
      pageIndex: state.page - 1,
      pageSize: state.perPage,
    }),
    [state.page, state.perPage]
  );
  const onPaginationChange = React.useCallback(
    (updaterOrValue: Updater<PaginationState>) => {
      const currentPagination = {
        pageIndex: state.page - 1,
        pageSize: state.perPage,
      };
      let newPagination: PaginationState;
      if (typeof updaterOrValue === "function") {
        newPagination = updaterOrValue(currentPagination);
      } else {
        newPagination = updaterOrValue;
      }
      dispatch({
        payload: {
          page: newPagination.pageIndex + 1,
          perPage: newPagination.pageSize,
        },
        type: "SET_PAGINATION",
      });
      if (customOnPaginationChangeRef.current) {
        customOnPaginationChangeRef.current(updaterOrValue);
      }
    },
    [state.page, state.perPage]
  );

  const onSortingChange = React.useCallback(
    (updaterOrValue: Updater<SortingState>) => {
      let newSorting: SortingState;
      if (typeof updaterOrValue === "function") {
        newSorting = updaterOrValue(state.sorting);
      } else {
        newSorting = updaterOrValue;
      }
      dispatch({
        payload: newSorting as ExtendedColumnSort<TData>[],
        type: "SET_SORTING",
      });
      if (customOnSortingChangeRef.current) {
        customOnSortingChangeRef.current(updaterOrValue);
      }
    },
    [state.sorting]
  );

  const customOnFilterChangeRef = React.useRef(customOnFilterChange);
  customOnFilterChangeRef.current = customOnFilterChange;

  const customOnGlobalFilterChangeRef = React.useRef(
    customOnGlobalFilterChange
  );
  customOnGlobalFilterChangeRef.current = customOnGlobalFilterChange;

  const customOnSortingChangeRef = React.useRef(customOnSortingChange);
  customOnSortingChangeRef.current = customOnSortingChange;

  const customOnPaginationChangeRef = React.useRef(customOnPaginationChange);
  customOnPaginationChangeRef.current = customOnPaginationChange;

  const onColumnFiltersChange = React.useCallback(
    (updaterOrValue: Updater<ColumnFiltersState>) => {
      const next =
        typeof updaterOrValue === "function"
          ? updaterOrValue(state.columnFilters)
          : updaterOrValue;
      dispatch({ payload: next, type: "SET_COLUMN_FILTERS" });
      if (customOnFilterChangeRef.current) {
        customOnFilterChangeRef.current(updaterOrValue);
      }
    },
    [state.columnFilters]
  );

  const onGlobalFilterChange = React.useCallback(
    (updaterOrValue: Updater<string>) => {
      const next =
        typeof updaterOrValue === "function"
          ? updaterOrValue(state.globalFilter)
          : updaterOrValue;
      dispatch({ payload: next, type: "SET_GLOBAL_FILTER" });
      if (customOnGlobalFilterChangeRef.current) {
        customOnGlobalFilterChangeRef.current(updaterOrValue);
      }
    },
    [state.globalFilter]
  );

  const direction = useDirection();

  const table = useAppTable(
    {
      ...tableProps,
      columnResizeDirection: direction,
      columns,
      defaultColumn: {
        ...tableProps.defaultColumn,
        enableColumnFilter: true,
        enableSorting: false,
        header: ({ column }) => {
          const { header: definedHeader, meta } = column.columnDef;
          const title =
            meta?.label ??
            (typeof definedHeader === "string" ? definedHeader : column.id);
          return <DataTableColumnHeader column={column} title={title} />;
        },
      },
      initialState,
      onColumnFiltersChange,
      onGlobalFilterChange,
      onPaginationChange,
      onSortingChange,
      pageCount,
      state: {
        columnFilters: state.columnFilters,
        globalFilter: state.globalFilter,
        pagination,
        sorting: state.sorting,
        ...(columnVisibility ? { columnVisibility } : {}),
      },
    },
    selectAppTableState
  );

  // The table owns its filter state after mount; a change made outside it (a
  // saved view applied) has to be pushed in. Not synced on every server reply,
  // because a slow reply would overwrite what the user has typed since.
  const syncFilters = React.useCallback(
    (columnFilters: ColumnFiltersState, globalFilter: string) =>
      dispatch({
        payload: { columnFilters, globalFilter },
        type: "SYNC_FILTERS",
      }),
    []
  );

  return { syncFilters, table };
}
