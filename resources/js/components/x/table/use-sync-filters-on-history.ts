import type { ColumnFiltersState } from "@tanstack/react-table";
import { useEffect, useRef } from "react";

type SyncFiltersOnHistoryOptions = {
  url: string;
  /** The table's filters as the server last reported them. */
  seeded: { columnFilters: ColumnFiltersState; globalFilter: string };
  syncFilters: (
    columnFilters: ColumnFiltersState,
    globalFilter: string
  ) => void;
};

/**
 * Browser Back/Forward restores the URL and the rows, but the table keeps
 * its own filter state after mount, so the chips and search box would show the
 * newer query. The next page change after a `popstate` pushes the server's
 * filters in. Table-initiated visits are left alone: syncing on every reply
 * would overwrite what the user typed while it was in flight.
 */
export function useSyncFiltersOnHistory({
  url,
  seeded,
  syncFilters,
}: SyncFiltersOnHistoryOptions): void {
  const seededRef = useRef(seeded);
  seededRef.current = seeded;
  const urlRef = useRef(url);
  urlRef.current = url;
  const poppedRef = useRef<boolean>(false);

  useEffect(() => {
    // A history entry with the same path and query (a hash change) brings no
    // new page, so it must not arm a sync for a later table-initiated visit.
    const onPopState = () => {
      poppedRef.current =
        window.location.pathname + window.location.search !== urlRef.current;
    };
    window.addEventListener("popstate", onPopState);

    return () => window.removeEventListener("popstate", onPopState);
  }, []);

  // biome-ignore lint/correctness/useExhaustiveDependencies: a new url is the signal that the history entry has landed
  useEffect(() => {
    if (!poppedRef.current) {
      return;
    }
    poppedRef.current = false;
    // After the render the restored page caused, so `seededRef` is current.
    const timer = setTimeout(
      () =>
        syncFilters(
          seededRef.current.columnFilters,
          seededRef.current.globalFilter
        ),
      0
    );

    return () => clearTimeout(timer);
  }, [url, syncFilters]);
}
