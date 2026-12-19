"use client";

import { usePage } from "@inertiajs/react";
import type { ColumnFiltersState } from "@tanstack/react-table";
import { useEffect, useState } from "react";
import { readState, tableQueryParams } from "@/hooks/use-server-table";
import { isActiveFilterValue } from "@/lib/data-table";
import type { SharedData } from "@/types";

export type FilterDraft = { filters: ColumnFiltersState; search: string };

const DEBOUNCE_MS = 400;
const FALLBACK_PER_PAGE = 10;

type PreviewCount = { count: number | null; loading: boolean };

function filtersByColumn(filters: ColumnFiltersState) {
  const byColumn: Record<string, string | string[]> = {};

  for (const filter of filters) {
    if (isActiveFilterValue(filter.value)) {
      byColumn[filter.id] = filter.value as string | string[];
    }
  }

  return byColumn;
}

/**
 * How many rows a draft filter set would match, without visiting it. Asks the
 * index route for the table's deferred prop alone (an Inertia partial reload
 * sent through `fetch`, so the URL, history and page props stay untouched) at
 * the smallest page size, and reads `meta.total`. Superseded requests are
 * aborted. Every failure leaves `count` null: the number is a hint, never a gate.
 */
export function useFilterPreviewCount({
  draft,
  enabled,
  propKey,
  routeUrl,
}: {
  draft: FilterDraft;
  enabled: boolean;
  propKey: string;
  routeUrl?: string;
}): PreviewCount {
  const { component, props, url, version } = usePage<SharedData>();
  const [result, setResult] = useState<PreviewCount>({
    count: null,
    loading: false,
  });
  const draftKey = JSON.stringify(draft);
  const perPageOptions = props.datatable?.perPageOptions;
  const perPage = perPageOptions?.length
    ? Math.min(...perPageOptions)
    : FALLBACK_PER_PAGE;

  // biome-ignore lint/correctness/useExhaustiveDependencies: `draftKey` stands in for `draft`, which is a new object every render
  useEffect(() => {
    if (!enabled) {
      setResult({ count: null, loading: false });
      return;
    }

    const controller = new AbortController();
    setResult({ count: null, loading: true });

    const timer = setTimeout(async () => {
      try {
        const current = readState(url, "search", perPage);
        const filters = filtersByColumn(draft.filters);
        // A tab on a column the draft filters is dropped on Apply, so the
        // count must not keep applying it.
        const tab = Object.fromEntries(
          Object.entries(current.tab).filter(([id]) => !(id in filters))
        );
        const query = new URLSearchParams(
          tableQueryParams(url, {
            ...current,
            filters,
            page: 1,
            perPage,
            search: draft.search,
            tab,
          })
        );
        const headers: Record<string, string> = {
          Accept: "text/html, application/xhtml+xml",
          "X-Inertia": "true",
          "X-Inertia-Partial-Component": component,
          "X-Inertia-Partial-Data": propKey,
          "X-Requested-With": "XMLHttpRequest",
        };
        if (version) {
          headers["X-Inertia-Version"] = version;
        }

        const response = await fetch(
          `${routeUrl ?? window.location.pathname}?${query}`,
          { headers, redirect: "manual", signal: controller.signal }
        );
        const body = response.ok ? await response.json() : null;
        const total = body?.props?.[propKey]?.meta?.total;

        setResult({
          count: typeof total === "number" ? total : null,
          loading: false,
        });
      } catch {
        if (!controller.signal.aborted) {
          setResult({ count: null, loading: false });
        }
      }
    }, DEBOUNCE_MS);

    return () => {
      clearTimeout(timer);
      controller.abort();
    };
  }, [component, draftKey, enabled, perPage, propKey, routeUrl, url, version]);

  return result;
}
