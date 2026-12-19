"use client";

import { router, usePage } from "@inertiajs/react";
import { useCallback, useMemo, useRef } from "react";
import type { SavedViewState } from "@/components/x/table/x-data-table-type";
import type { SharedData } from "@/types";

/** Strips the leading `-` that marks a descending sort in the query string. */
const LEADING_MINUS = /^-/u;

const DEFAULT_DEBOUNCE_MS = 350;
const FALLBACK_PER_PAGE = 10;
const FILTER_KEY_REGEX = /^filter\[(.+)\]$/u;
const TAB_KEY_REGEX = /^tab\[(.+)\]$/u;

/**
 * Serialize a `col -> value` map into bracketed query params (`prefix[col]=v`).
 * Array values are comma-joined. Empty entries are dropped; when `dropComma` is
 * set a fully-empty range (`","`) is dropped too, while open-ended slots like
 * `"from,"` and `0` survive (ranges/date-ranges rely on this).
 */
function appendBracketParams(
  params: Record<string, string>,
  prefix: string,
  source: Record<string, string | string[]>,
  dropComma: boolean
): void {
  for (const [column, value] of Object.entries(source)) {
    const serialized = Array.isArray(value)
      ? value.map((item) => item ?? "").join(",")
      : value;
    const isEmpty =
      serialized === "" ||
      serialized === undefined ||
      (dropComma && serialized === ",");
    if (!isEmpty) {
      params[`${prefix}[${column}]`] = String(serialized);
    }
  }
}

/** The query keys this hook writes, and so is entitled to rewrite. */
const OWNED_PARAMS = new Set(["page", "perPage", "sort"]);

/**
 * Query params this hook does not own, such as a record page's `?section=`. A bare `tab`
 * is foreign while `tab[col]` (a preset filter tab) is ours.
 */
function foreignParams(url: string): Record<string, string> {
  const params: Record<string, string> = {};

  for (const [key, value] of new URLSearchParams(url.split("?")[1] ?? "")) {
    if (
      !(
        OWNED_PARAMS.has(key) ||
        FILTER_KEY_REGEX.test(key) ||
        TAB_KEY_REGEX.test(key)
      )
    ) {
      params[key] = value;
    }
  }

  return params;
}

export type ServerTableSort = { id: string; desc: boolean };

export type ServerTableState = {
  page: number;
  perPage: number;
  sort?: ServerTableSort;
  filters: Record<string, string | string[]>;
  /** Preset filter tabs, kept separate from `filters` so they don't count as
   * active column filters. Serialized as `tab[col]=value`. */
  tab: Record<string, string | string[]>;
  search: string;
};

export type UseServerTableOptions = {
  /** Deferred prop key(s) to reload on each change, e.g. ["users"]. */
  only: string[];
  /** Target URL to visit (Wayfinder `.url()`). Falls back to current pathname. */
  routeUrl?: string;
  /** Column name that carries the global search term (maps to `filter[search]`). */
  searchParam?: string;
  /** Debounce for the search input, in ms. */
  debounceMs?: number;
};

/**
 * Reads the current data-table state from the URL using Spatie's query-builder
 * conventions (`filter[col]=`, `sort=col` / `sort=-col`, `page=`, `perPage=`).
 */
export function readState(
  url: string,
  searchParam: string,
  defaultPerPage: number
): ServerTableState {
  const params = new URLSearchParams(url.split("?")[1] ?? "");
  const filters: Record<string, string | string[]> = {};
  const tab: Record<string, string | string[]> = {};
  let search = "";

  for (const [key, value] of params.entries()) {
    const tabMatch = key.match(TAB_KEY_REGEX);
    if (tabMatch) {
      tab[tabMatch[1]] = value.includes(",") ? value.split(",") : value;
      continue;
    }
    const match = key.match(FILTER_KEY_REGEX);
    if (!match) {
      continue;
    }
    const [, column] = match;
    if (column === searchParam) {
      search = value;
      continue;
    }
    filters[column] = value.includes(",") ? value.split(",") : value;
  }

  const rawSort = params.get("sort") ?? undefined;
  const sort = rawSort
    ? { desc: rawSort.startsWith("-"), id: rawSort.replace(LEADING_MINUS, "") }
    : undefined;

  return {
    filters,
    page: Number(params.get("page") ?? 1),
    perPage: Number(params.get("perPage") ?? defaultPerPage),
    search,
    sort,
    tab,
  };
}

/**
 * The query a table state serializes to, keeping the params this hook does not
 * own (`?section=`). Shared with the filter sheet's result-count request so the
 * two can never disagree about what a filter set means.
 */
export function tableQueryParams(
  url: string,
  merged: ServerTableState,
  searchParam = "search"
): Record<string, string> {
  const params: Record<string, string> = foreignParams(url);

  if (merged.sort) {
    params.sort = `${merged.sort.desc ? "-" : ""}${merged.sort.id}`;
  }

  // Preserve positions for array filters: `0` and open-ended slots must
  // survive (e.g. range `[0, 100]` → "0,100", date `[from, undefined]` →
  // "from,"), but drop a fully-empty range (",").
  appendBracketParams(params, "filter", merged.filters, true);
  // Tabs never carry open-ended ranges, so a "," is a real (kept) value.
  appendBracketParams(params, "tab", merged.tab, false);

  if (merged.search.trim() !== "") {
    params[`filter[${searchParam}]`] = merged.search.trim();
  }

  if (merged.perPage) {
    params.perPage = String(merged.perPage);
  }
  if (merged.page > 1) {
    params.page = String(merged.page);
  }

  return params;
}

/** The slice of a saved view that lives in the URL. */
export type ServerTableViewState = Pick<
  SavedViewState,
  "filter" | "perPage" | "sort" | "tab"
>;

/** PHP encodes an empty map as `[]`, so a stored view can hand back either. */
function asMap<V>(value: Record<string, V> | undefined): Record<string, V> {
  return value && !Array.isArray(value) ? value : {};
}

/** The URL state of a table as a saved view stores it, search folded into `filter`. */
export function viewStateOf(
  state: ServerTableState,
  searchParam = "search"
): ServerTableViewState {
  return {
    filter:
      state.search.trim() === ""
        ? state.filters
        : { ...state.filters, [searchParam]: state.search.trim() },
    perPage: state.perPage,
    sort: state.sort ? `${state.sort.desc ? "-" : ""}${state.sort.id}` : null,
    tab: state.tab,
  };
}

export function useServerTable(options: UseServerTableOptions) {
  const {
    only,
    routeUrl,
    searchParam = "search",
    debounceMs = DEFAULT_DEBOUNCE_MS,
  } = options;

  // Re-read on every navigation so filter/sort/search merges reflect the
  // current URL, not a snapshot frozen at mount.
  const { url, props } = usePage<SharedData>();
  const defaultPerPage = props.datatable?.perPage ?? FALLBACK_PER_PAGE;
  const state = useMemo(
    () => readState(url, searchParam, defaultPerPage),
    [url, searchParam, defaultPerPage]
  );
  const debounceRef = useRef<ReturnType<typeof setTimeout> | null>(null);

  const buildParams = useCallback(
    (next: Partial<ServerTableState>): Record<string, string> =>
      tableQueryParams(url, { ...state, ...next }, searchParam),
    [state, searchParam, url]
  );

  const visit = useCallback(
    (
      next: Partial<ServerTableState>,
      resetPage = true,
      onFinish?: () => void
    ) => {
      const params = buildParams(resetPage ? { ...next, page: 1 } : next);
      router.get(routeUrl ?? window.location.pathname, params, {
        onFinish,
        only,
        preserveScroll: true,
        preserveState: true,
        replace: true,
      });
    },
    [buildParams, only, routeUrl]
  );

  // All mutations accumulate into one pending patch and flush as a single
  // visit. This keeps search + filters + sort in the *same* request so they
  // never clobber each other, and (when debounced) coalesces per-keystroke
  // typing into one request instead of one per character.
  const pendingRef = useRef<Partial<ServerTableState>>({});

  const flush = useCallback(() => {
    if (debounceRef.current !== null) {
      clearTimeout(debounceRef.current);
      debounceRef.current = null;
    }
    const patch = pendingRef.current;
    pendingRef.current = {};
    // Any change other than paging alone should return to the first page.
    const keys = Object.keys(patch);
    const onlyPage = keys.length === 1 && keys[0] === "page";
    visit(patch, !onlyPage);
  }, [visit]);

  const queue = useCallback(
    (patch: Partial<ServerTableState>, debounce: boolean) => {
      pendingRef.current = { ...pendingRef.current, ...patch };
      if (debounce) {
        if (debounceRef.current !== null) {
          clearTimeout(debounceRef.current);
        }
        debounceRef.current = setTimeout(flush, debounceMs);
      } else {
        flush();
      }
    },
    [flush, debounceMs]
  );

  const setPage = useCallback(
    (page: number) => queue({ page }, false),
    [queue]
  );
  const setPerPage = useCallback(
    (perPage: number) => queue({ perPage }, false),
    [queue]
  );
  const setSort = useCallback(
    (sort?: ServerTableSort) => queue({ sort }, false),
    [queue]
  );
  const setFilter = useCallback(
    (column: string, value: string | string[] | undefined) =>
      queue({ filters: { ...state.filters, [column]: value ?? "" } }, true),
    [queue, state.filters]
  );
  // Replace the entire column-filter set. Debounced so rapid typing / multi
  // toggles collapse into one request carrying the full filter map.
  const setFilters = useCallback(
    (filters: Record<string, string | string[]>) => queue({ filters }, true),
    [queue]
  );
  const setSearch = useCallback(
    (search: string) => queue({ search }, true),
    [queue]
  );
  // Replace the preset-tab selection. Not debounced: tab clicks are discrete.
  const setTab = useCallback(
    (tab: Record<string, string | string[]>) => queue({ tab }, false),
    [queue]
  );
  // One visit replacing filter, tab, sort and page size, from page 1. Queued
  // changes are dropped: they were made against the view being left.
  const applyState = useCallback(
    (view: Partial<ServerTableViewState>, onFinish?: () => void) => {
      if (debounceRef.current !== null) {
        clearTimeout(debounceRef.current);
        debounceRef.current = null;
      }
      pendingRef.current = {};

      const { [searchParam]: search = "", ...filters } = asMap(view.filter);

      visit(
        {
          filters,
          perPage: view.perPage ?? state.perPage,
          search: String(search),
          sort: view.sort
            ? {
                desc: view.sort.startsWith("-"),
                id: view.sort.replace(LEADING_MINUS, ""),
              }
            : undefined,
          tab: asMap(view.tab),
        },
        true,
        onFinish
      );
    },
    [searchParam, state.perPage, visit]
  );
  const reset = useCallback(() => {
    // Drop any queued/debounced change so it can't re-apply after the reset.
    if (debounceRef.current !== null) {
      clearTimeout(debounceRef.current);
      debounceRef.current = null;
    }
    pendingRef.current = {};
    router.get(routeUrl ?? window.location.pathname, foreignParams(url), {
      only,
      preserveScroll: true,
      replace: true,
    });
  }, [only, routeUrl, url]);

  return {
    applyState,
    reset,
    setFilter,
    setFilters,
    setPage,
    setPerPage,
    setSearch,
    setSort,
    setTab,
    state,
  };
}
