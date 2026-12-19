import { act, renderHook } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import {
  type FilterDraft,
  useFilterPreviewCount,
} from "@/hooks/use-filter-preview-count";

vi.mock("@inertiajs/react", () => ({
  usePage: () => ({
    component: "admin/products/index",
    props: { datatable: { perPage: 25, perPageOptions: [25, 10, 50] } },
    url: "/admin/products?sort=-name&section=stock&tab[status]=1&page=3",
    version: "v1",
  }),
}));

const fetchMock = vi.fn();

function inertiaResponse(total: number) {
  return {
    json: async () => ({ props: { products: { meta: { total } } } }),
    ok: true,
    status: 200,
  };
}

function draft(value: string): FilterDraft {
  return { filters: [{ id: "category", value: [value] }], search: "lamp" };
}

async function settle(ms = 400) {
  await act(async () => {
    await vi.advanceTimersByTimeAsync(ms);
  });
}

function render(initial: FilterDraft, enabled = true) {
  return renderHook(
    ({ current, on }) =>
      useFilterPreviewCount({
        draft: current,
        enabled: on,
        propKey: "products",
        routeUrl: "/admin/products",
      }),
    { initialProps: { current: initial, on: enabled } }
  );
}

beforeEach(() => {
  vi.useFakeTimers();
  fetchMock.mockReset();
  vi.stubGlobal("fetch", fetchMock);
});

afterEach(() => {
  vi.useRealTimers();
  vi.unstubAllGlobals();
});

describe("useFilterPreviewCount", () => {
  it("debounces 400 ms and asks for the deferred prop only", async () => {
    fetchMock.mockResolvedValue(inertiaResponse(12));
    const { result, rerender } = render(draft("a"));

    await settle(300);
    expect(fetchMock).not.toHaveBeenCalled();
    expect(result.current.loading).toBe(true);

    rerender({ current: draft("b"), on: true });
    await settle(300);
    expect(fetchMock).not.toHaveBeenCalled();

    await settle(100);
    expect(fetchMock).toHaveBeenCalledTimes(1);

    const [url, init] = fetchMock.mock.calls[0];
    const query = new URL(url, "http://localhost").searchParams;

    expect(url.startsWith("/admin/products?")).toBe(true);
    expect(query.get("filter[category]")).toBe("b");
    expect(query.get("filter[search]")).toBe("lamp");
    expect(query.get("tab[status]")).toBe("1");
    expect(query.get("sort")).toBe("-name");
    expect(query.get("perPage")).toBe("10");
    expect(query.has("page")).toBe(false);
    expect(init.headers).toMatchObject({
      "X-Inertia": "true",
      "X-Inertia-Partial-Component": "admin/products/index",
      "X-Inertia-Partial-Data": "products",
      "X-Inertia-Version": "v1",
    });
  });

  it("returns meta.total from the partial response", async () => {
    fetchMock.mockResolvedValue(inertiaResponse(12));
    const { result } = render(draft("a"));

    await settle();

    expect(result.current).toEqual({ count: 12, loading: false });
  });

  it("aborts the superseded request and keeps only the latest count", async () => {
    const signals: AbortSignal[] = [];
    fetchMock.mockImplementation(
      (_url: string, init: { signal: AbortSignal }) => {
        signals.push(init.signal);
        return new Promise((resolve, reject) => {
          init.signal.addEventListener("abort", () =>
            reject(new DOMException("aborted", "AbortError"))
          );
          if (signals.length === 2) {
            resolve(inertiaResponse(7));
          }
        });
      }
    );
    const { result, rerender } = render(draft("a"));

    await settle();
    expect(signals).toHaveLength(1);
    expect(signals[0].aborted).toBe(false);

    rerender({ current: draft("b"), on: true });
    await settle();

    expect(signals[0].aborted).toBe(true);
    expect(signals[1].aborted).toBe(false);
    expect(result.current).toEqual({ count: 7, loading: false });
  });

  it("aborts an in-flight request when disabled", async () => {
    let signal: AbortSignal | undefined;
    fetchMock.mockImplementation(
      (_url: string, init: { signal: AbortSignal }) => {
        ({ signal } = init);
        return new Promise(() => undefined);
      }
    );
    const { result, rerender } = render(draft("a"));

    await settle();
    rerender({ current: draft("a"), on: false });

    expect(signal?.aborted).toBe(true);
    expect(result.current).toEqual({ count: null, loading: false });
  });

  it("does not fetch while disabled", async () => {
    const { result } = render(draft("a"), false);

    await settle(1000);

    expect(fetchMock).not.toHaveBeenCalled();
    expect(result.current).toEqual({ count: null, loading: false });
  });

  it.each([
    ["a network error", () => fetchMock.mockRejectedValue(new TypeError("x"))],
    [
      "a 409 version mismatch",
      () =>
        fetchMock.mockResolvedValue({
          json: async () => ({}),
          ok: false,
          status: 409,
        }),
    ],
    [
      "a 422",
      () =>
        fetchMock.mockResolvedValue({
          json: async () => ({}),
          ok: false,
          status: 422,
        }),
    ],
    [
      "a body without the prop",
      () =>
        fetchMock.mockResolvedValue({
          json: async () => ({ props: {} }),
          ok: true,
          status: 200,
        }),
    ],
  ])("falls back to no count on %s", async (_name, arrange) => {
    arrange();
    const { result } = render(draft("a"));

    await settle();

    expect(result.current).toEqual({ count: null, loading: false });
  });

  it("drops a stale count as soon as the draft changes", async () => {
    fetchMock.mockResolvedValue(inertiaResponse(12));
    const { result, rerender } = render(draft("a"));

    await settle();
    expect(result.current.count).toBe(12);

    rerender({ current: draft("b"), on: true });

    expect(result.current).toEqual({ count: null, loading: true });
  });
});
