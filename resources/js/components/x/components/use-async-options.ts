import { useCallback, useEffect, useRef, useState } from "react";

export type AsyncLoadResult<TItem> = {
  options: TItem[];
  hasMore?: boolean;
};

export type AsyncLoaderParams = {
  query: string;
  page: number;
  /**
   * Aborted when a newer request supersedes this one, or when the component
   * unmounts. Forward it to `fetch` — a custom loader may ignore it, in which
   * case the response is discarded rather than cancelled.
   */
  signal: AbortSignal;
};

export type AsyncLoader<TItem> = (
  params: AsyncLoaderParams
) => Promise<AsyncLoadResult<TItem>>;

export type UseAsyncOptionsParams<TItem> = {
  /** `null` puts the caller in static mode: nothing is ever fetched. */
  loader: AsyncLoader<TItem> | null;
  /** Only fetches while true — the popover/overlay being open. */
  open: boolean;
  /** The search term, already debounced by the caller. */
  query: string;
  /** Receives every freshly loaded page, e.g. to cache option labels. */
  onLoaded?: (items: TItem[]) => void;
  /** Shown when a request fails and the error carries no message. */
  fallbackErrorMessage?: string;
};

export type UseAsyncOptionsResult<TItem> = {
  options: TItem[];
  loading: boolean;
  hasMore: boolean;
  /** Non-null once a request has failed; cleared by the next successful load. */
  error: string | null;
  /** Append the next page. A no-op while loading or when nothing follows. */
  loadMore: () => void;
  /** Re-run the first page for the current query after a failure. */
  retry: () => void;
};

const DEFAULT_ERROR_MESSAGE = "Could not load options.";

function isAbortError(reason: unknown): boolean {
  return reason instanceof DOMException && reason.name === "AbortError";
}

function toErrorMessage(reason: unknown, fallback: string): string {
  return reason instanceof Error && reason.message ? reason.message : fallback;
}

/**
 * Search + infinite-scroll pagination for an async option source, shared by
 * `XDropdown` and `XTags`.
 *
 * Extracted because both components had grown their own copy of this loop and
 * the copies had already drifted: only one of them guarded against a slow
 * earlier response landing after a fast later one, so the other could show
 * results for a query the user had already typed past. Keeping one
 * implementation is what stops that happening a third time.
 *
 * Two ordering protections, because they cover different failures:
 *  - every request is given an `AbortSignal`, so a superseded `fetch` is
 *    actually cancelled rather than left running;
 *  - each request also carries a sequence number checked after the `await`, so
 *    a loader that ignores the signal still cannot write a stale result.
 */
export function useAsyncOptions<TItem>({
  loader,
  open,
  query,
  onLoaded,
  fallbackErrorMessage = DEFAULT_ERROR_MESSAGE,
}: UseAsyncOptionsParams<TItem>): UseAsyncOptionsResult<TItem> {
  const [options, setOptions] = useState<TItem[]>([]);
  const [page, setPage] = useState(1);
  const [hasMore, setHasMore] = useState(false);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);

  // Monotonic id of the most recently *started* request. A response whose id no
  // longer matches has been superseded and must not touch state.
  const requestIdRef = useRef(0);
  const controllerRef = useRef<AbortController | null>(null);

  // Held in a ref so an inline `onLoaded` (a new function every render) cannot
  // change `load`'s identity and refire the effect below on every parent render.
  const onLoadedRef = useRef(onLoaded);
  onLoadedRef.current = onLoaded;

  const load = useCallback(
    async (search: string, pageNumber: number, append: boolean) => {
      if (!loader) {
        return;
      }

      controllerRef.current?.abort();
      const controller = new AbortController();
      controllerRef.current = controller;

      requestIdRef.current += 1;
      const requestId = requestIdRef.current;
      const isCurrent = () => requestIdRef.current === requestId;

      setLoading(true);

      try {
        const result = await loader({
          page: pageNumber,
          query: search,
          signal: controller.signal,
        });

        if (!isCurrent()) {
          return;
        }

        onLoadedRef.current?.(result.options);
        setOptions((previous) =>
          append ? [...previous, ...result.options] : result.options
        );
        setHasMore(Boolean(result.hasMore));
        setPage(pageNumber);
        setError(null);
      } catch (reason) {
        // An abort is this hook superseding itself, not a failure to report.
        if (isAbortError(reason) || !isCurrent()) {
          return;
        }

        if (!append) {
          setOptions([]);
        }
        setHasMore(false);
        setError(toErrorMessage(reason, fallbackErrorMessage));
      } finally {
        if (isCurrent()) {
          setLoading(false);
        }
      }
    },
    [loader, fallbackErrorMessage]
  );

  // (Re)load the first page when opened and whenever the search term changes.
  useEffect(() => {
    if (open && loader) {
      load(query, 1, false);
    }
  }, [open, query, loader, load]);

  // A request still in flight when the component goes away has nobody to
  // deliver to; cancelling it also releases the connection.
  useEffect(
    () => () => {
      requestIdRef.current += 1;
      controllerRef.current?.abort();
    },
    []
  );

  const loadMore = useCallback(() => {
    if (loading || !hasMore) {
      return;
    }
    load(query, page + 1, true);
  }, [loading, hasMore, load, query, page]);

  const retry = useCallback(() => {
    load(query, 1, false);
  }, [load, query]);

  return { error, hasMore, loading, loadMore, options, retry };
}
