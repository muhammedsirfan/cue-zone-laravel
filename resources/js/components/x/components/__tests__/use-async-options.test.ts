import { act, renderHook, waitFor } from "@testing-library/react";
import { describe, expect, it, vi } from "vitest";
import {
  type AsyncLoaderParams,
  type AsyncLoadResult,
  useAsyncOptions,
} from "../use-async-options";

type Deferred<T> = {
  promise: Promise<T>;
  resolve: (value: T) => void;
  reject: (reason?: unknown) => void;
};

function deferred<T>(): Deferred<T> {
  const box: {
    resolve: (value: T) => void;
    reject: (reason?: unknown) => void;
  } = {
    reject: () => undefined,
    resolve: () => undefined,
  };
  const promise = new Promise<T>((resolve, reject) => {
    box.resolve = resolve;
    box.reject = reject;
  });

  return { promise, reject: box.reject, resolve: box.resolve };
}

function pagedLoader() {
  return vi.fn(({ query, page }: AsyncLoaderParams) =>
    Promise.resolve<AsyncLoadResult<string>>({
      hasMore: true,
      options: [`${query || "all"}-${page}`],
    })
  );
}

function pagesRequested(loader: ReturnType<typeof pagedLoader>): number[] {
  return loader.mock.calls.map(([params]) => params.page);
}

describe("useAsyncOptions static mode", () => {
  it("never loads when the loader is null, even while open", async () => {
    const { result } = renderHook(() =>
      useAsyncOptions<string>({ loader: null, open: true, query: "" })
    );

    await act(() => Promise.resolve());

    expect(result.current.options).toEqual([]);
    expect(result.current.loading).toBe(false);
    expect(result.current.error).toBeNull();
  });

  it("leaves retry inert rather than hanging on a permanent spinner", async () => {
    const { result } = renderHook(() =>
      useAsyncOptions<string>({ loader: null, open: true, query: "" })
    );

    act(() => result.current.retry());
    await act(() => Promise.resolve());

    expect(result.current.loading).toBe(false);
  });
});

describe("useAsyncOptions first page", () => {
  it("loads nothing until it is opened", async () => {
    const loader = pagedLoader();
    const { result, rerender } = renderHook(
      ({ open }) => useAsyncOptions<string>({ loader, open, query: "" }),
      { initialProps: { open: false } }
    );

    await act(() => Promise.resolve());
    expect(loader).not.toHaveBeenCalled();

    rerender({ open: true });

    await waitFor(() => expect(result.current.options).toEqual(["all-1"]));
    expect(pagesRequested(loader)).toEqual([1]);
  });

  it("reports hasMore from the result so the caller can offer another page", async () => {
    const loader = vi.fn(() =>
      Promise.resolve<AsyncLoadResult<string>>({
        hasMore: false,
        options: ["a"],
      })
    );
    const { result } = renderHook(() =>
      useAsyncOptions<string>({ loader, open: true, query: "" })
    );

    await waitFor(() => expect(result.current.options).toEqual(["a"]));
    expect(result.current.hasMore).toBe(false);
  });

  it("treats a result with no hasMore field as the end of the list", async () => {
    const loader = vi.fn(() =>
      Promise.resolve<AsyncLoadResult<string>>({ options: ["a"] })
    );
    const { result } = renderHook(() =>
      useAsyncOptions<string>({ loader, open: true, query: "" })
    );

    await waitFor(() => expect(result.current.options).toEqual(["a"]));
    expect(result.current.hasMore).toBe(false);
  });

  it("hands every freshly loaded page to onLoaded so labels can be cached", async () => {
    const loader = pagedLoader();
    const onLoaded = vi.fn();
    const { result } = renderHook(() =>
      useAsyncOptions<string>({ loader, onLoaded, open: true, query: "" })
    );

    await waitFor(() => expect(result.current.options).toEqual(["all-1"]));
    act(() => result.current.loadMore());
    await waitFor(() =>
      expect(result.current.options).toEqual(["all-1", "all-2"])
    );

    expect(onLoaded).toHaveBeenNthCalledWith(1, ["all-1"]);
    expect(onLoaded).toHaveBeenNthCalledWith(2, ["all-2"]);
  });
});

describe("useAsyncOptions pagination", () => {
  it("appends each page and advances one page at a time", async () => {
    const loader = pagedLoader();
    const { result } = renderHook(() =>
      useAsyncOptions<string>({ loader, open: true, query: "" })
    );

    await waitFor(() => expect(result.current.options).toEqual(["all-1"]));

    act(() => result.current.loadMore());
    await waitFor(() =>
      expect(result.current.options).toEqual(["all-1", "all-2"])
    );

    act(() => result.current.loadMore());
    await waitFor(() =>
      expect(result.current.options).toEqual(["all-1", "all-2", "all-3"])
    );

    expect(pagesRequested(loader)).toEqual([1, 2, 3]);
  });

  it("does not ask for another page once the server said there are none", async () => {
    const loader = vi.fn(() =>
      Promise.resolve<AsyncLoadResult<string>>({
        hasMore: false,
        options: ["a"],
      })
    );
    const { result } = renderHook(() =>
      useAsyncOptions<string>({ loader, open: true, query: "" })
    );

    await waitFor(() => expect(result.current.options).toEqual(["a"]));
    act(() => result.current.loadMore());
    await act(() => Promise.resolve());

    expect(loader).toHaveBeenCalledTimes(1);
  });

  it("ignores loadMore while a page is still in flight", async () => {
    const secondPage = deferred<AsyncLoadResult<string>>();
    const loader = vi.fn(({ page }: AsyncLoaderParams) =>
      page === 1
        ? Promise.resolve<AsyncLoadResult<string>>({
            hasMore: true,
            options: ["a"],
          })
        : secondPage.promise
    );
    const { result } = renderHook(() =>
      useAsyncOptions<string>({ loader, open: true, query: "" })
    );

    await waitFor(() => expect(result.current.options).toEqual(["a"]));

    act(() => result.current.loadMore());
    await waitFor(() => expect(result.current.loading).toBe(true));

    act(() => result.current.loadMore());
    expect(loader).toHaveBeenCalledTimes(2);

    await act(async () => {
      secondPage.resolve({ hasMore: false, options: ["b"] });
      await secondPage.promise;
    });

    expect(result.current.options).toEqual(["a", "b"]);
  });

  it("restarts at page 1 and replaces the list when the query changes", async () => {
    const loader = pagedLoader();
    const { result, rerender } = renderHook(
      ({ query }) => useAsyncOptions<string>({ loader, open: true, query }),
      { initialProps: { query: "" } }
    );

    await waitFor(() => expect(result.current.options).toEqual(["all-1"]));
    act(() => result.current.loadMore());
    await waitFor(() =>
      expect(result.current.options).toEqual(["all-1", "all-2"])
    );

    rerender({ query: "ab" });

    await waitFor(() => expect(result.current.options).toEqual(["ab-1"]));
    expect(pagesRequested(loader)).toEqual([1, 2, 1]);
  });

  it("counts from page 1 again after a query change, not from where it left off", async () => {
    const loader = pagedLoader();
    const { result, rerender } = renderHook(
      ({ query }) => useAsyncOptions<string>({ loader, open: true, query }),
      { initialProps: { query: "" } }
    );

    await waitFor(() => expect(result.current.options).toEqual(["all-1"]));
    act(() => result.current.loadMore());
    await waitFor(() =>
      expect(result.current.options).toEqual(["all-1", "all-2"])
    );

    rerender({ query: "ab" });
    await waitFor(() => expect(result.current.options).toEqual(["ab-1"]));

    act(() => result.current.loadMore());
    await waitFor(() =>
      expect(result.current.options).toEqual(["ab-1", "ab-2"])
    );

    expect(pagesRequested(loader)).toEqual([1, 2, 1, 2]);
  });
});

describe("useAsyncOptions failures", () => {
  it("clears the stale list and reports the failure for a first page", async () => {
    const loader = vi.fn(() =>
      Promise.reject(new Error("Service unavailable"))
    );
    const { result, rerender } = renderHook(
      ({ query }) => useAsyncOptions<string>({ loader, open: true, query }),
      { initialProps: { query: "" } }
    );

    await waitFor(() =>
      expect(result.current.error).toBe("Service unavailable")
    );
    expect(result.current.options).toEqual([]);
    expect(result.current.hasMore).toBe(false);
    expect(result.current.loading).toBe(false);

    rerender({ query: "x" });
    await waitFor(() => expect(loader).toHaveBeenCalledTimes(2));
  });

  it("keeps the pages already loaded when a later page fails", async () => {
    const loader = vi.fn(({ page }: AsyncLoaderParams) =>
      page === 1
        ? Promise.resolve<AsyncLoadResult<string>>({
            hasMore: true,
            options: ["a"],
          })
        : Promise.reject(new Error("Page 2 exploded"))
    );
    const { result } = renderHook(() =>
      useAsyncOptions<string>({ loader, open: true, query: "" })
    );

    await waitFor(() => expect(result.current.options).toEqual(["a"]));
    act(() => result.current.loadMore());

    await waitFor(() => expect(result.current.error).toBe("Page 2 exploded"));
    expect(result.current.options).toEqual(["a"]);
    expect(result.current.hasMore).toBe(false);
  });

  it("falls back to the caller's message when the failure carries none", async () => {
    // biome-ignore lint/suspicious/useErrorMessage: the empty message is the case under test
    const loader = vi.fn(() => Promise.reject(new Error("")));
    const { result } = renderHook(() =>
      useAsyncOptions<string>({
        fallbackErrorMessage: "Could not load regions.",
        loader,
        open: true,
        query: "",
      })
    );

    await waitFor(() =>
      expect(result.current.error).toBe("Could not load regions.")
    );
  });

  it("falls back to the caller's message when the rejection is not an Error", async () => {
    const loader = vi.fn(() => Promise.reject("boom"));
    const { result } = renderHook(() =>
      useAsyncOptions<string>({
        fallbackErrorMessage: "Could not load regions.",
        loader,
        open: true,
        query: "",
      })
    );

    await waitFor(() =>
      expect(result.current.error).toBe("Could not load regions.")
    );
  });

  it("clears the error and restores the list when retry succeeds", async () => {
    let attempt = 0;
    const loader = vi.fn(() => {
      attempt += 1;
      return attempt === 1
        ? Promise.reject(new Error("Service unavailable"))
        : Promise.resolve<AsyncLoadResult<string>>({
            hasMore: false,
            options: ["recovered"],
          });
    });
    const { result } = renderHook(() =>
      useAsyncOptions<string>({ loader, open: true, query: "" })
    );

    await waitFor(() =>
      expect(result.current.error).toBe("Service unavailable")
    );

    act(() => result.current.retry());

    await waitFor(() => expect(result.current.options).toEqual(["recovered"]));
    expect(result.current.error).toBeNull();
  });

  it("retries the query the user has now, not the one that failed", async () => {
    const loader = vi.fn(({ query }: AsyncLoaderParams) =>
      query === "old"
        ? Promise.reject(new Error("Service unavailable"))
        : Promise.resolve<AsyncLoadResult<string>>({ options: [query] })
    );
    const { result, rerender } = renderHook(
      ({ query }) => useAsyncOptions<string>({ loader, open: true, query }),
      { initialProps: { query: "old" } }
    );

    await waitFor(() =>
      expect(result.current.error).toBe("Service unavailable")
    );

    rerender({ query: "new" });
    await waitFor(() => expect(result.current.options).toEqual(["new"]));

    act(() => result.current.retry());
    await act(() => Promise.resolve());

    const [lastParams] = loader.mock.calls.at(-1) ?? [];
    expect(lastParams?.query).toBe("new");
  });

  it("does not report a superseded request's abort as a load failure", async () => {
    const loader = vi.fn(
      ({ query, signal }: AsyncLoaderParams) =>
        new Promise<AsyncLoadResult<string>>((resolve, reject) => {
          if (query === "") {
            signal.addEventListener("abort", () =>
              reject(new DOMException("Aborted", "AbortError"))
            );
            return;
          }
          resolve({ options: ["fresh"] });
        })
    );
    const { result, rerender } = renderHook(
      ({ query }) => useAsyncOptions<string>({ loader, open: true, query }),
      { initialProps: { query: "" } }
    );

    await waitFor(() => expect(loader).toHaveBeenCalledTimes(1));
    rerender({ query: "ab" });

    await waitFor(() => expect(result.current.options).toEqual(["fresh"]));
    expect(result.current.error).toBeNull();
  });

  it("discards a superseded failure instead of overwriting a newer success", async () => {
    const slowFailure = deferred<AsyncLoadResult<string>>();
    const loader = vi.fn(({ query }: AsyncLoaderParams) =>
      query === ""
        ? slowFailure.promise
        : Promise.resolve<AsyncLoadResult<string>>({ options: ["fresh"] })
    );
    const { result, rerender } = renderHook(
      ({ query }) => useAsyncOptions<string>({ loader, open: true, query }),
      { initialProps: { query: "" } }
    );

    await waitFor(() => expect(loader).toHaveBeenCalledTimes(1));
    rerender({ query: "ab" });
    await waitFor(() => expect(result.current.options).toEqual(["fresh"]));

    await act(async () => {
      slowFailure.reject(new Error("Stale failure"));
      await slowFailure.promise.catch(() => undefined);
    });

    expect(result.current.error).toBeNull();
    expect(result.current.options).toEqual(["fresh"]);
  });
});
