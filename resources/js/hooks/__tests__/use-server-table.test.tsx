import { act, renderHook } from "@testing-library/react";
import { beforeEach, describe, expect, it, vi } from "vitest";

const routerGet = vi.hoisted(() => vi.fn());
const page = vi.hoisted(() => ({ props: {}, url: "/admin/products" }));

vi.mock("@inertiajs/react", () => ({
  router: { get: routerGet },
  usePage: () => page,
}));

const { useServerTable } = await import("../use-server-table");

/** The params object the hook handed to `router.get` on its last visit. */
function lastParams(): Record<string, string> {
  return routerGet.mock.calls.at(-1)?.[1] as Record<string, string>;
}

beforeEach(() => {
  routerGet.mockClear();
  page.url = "/admin/products";
});

describe("useServerTable", () => {
  it("preserves a query param it does not own", () => {
    page.url = "/admin/products?tab=tasks";

    const { result } = renderHook(() => useServerTable({ only: ["rows"] }));

    act(() => result.current.setSort({ desc: true, id: "name" }));

    expect(lastParams()).toMatchObject({ sort: "-name", tab: "tasks" });
  });

  /* A bare `tab` is somebody else's; `tab[col]` is a preset filter and ours. */
  it("still rewrites its own bracketed tab filters", () => {
    page.url = "/admin/products?tab=tasks&tab%5Bstate%5D=open";

    const { result } = renderHook(() => useServerTable({ only: ["rows"] }));

    act(() => result.current.setTab({ state: "closed" }));

    expect(lastParams()).toEqual({
      perPage: "10",
      tab: "tasks",
      "tab[state]": "closed",
    });
  });

  it("keeps rebuilding sort, filters and paging from its own state", () => {
    page.url =
      "/admin/products?tab=tasks&sort=-name&page=4&filter%5Bstatus%5D=open";

    const { result } = renderHook(() => useServerTable({ only: ["rows"] }));

    act(() => result.current.setSort({ desc: false, id: "code" }));

    expect(lastParams()).toEqual({
      "filter[status]": "open",
      perPage: "10",
      sort: "code",
      tab: "tasks",
    });
  });

  /* Reset clears the table, not the page it is sitting on. */
  it("keeps a foreign param through a reset", () => {
    page.url = "/admin/products?tab=tasks&sort=-name";

    const { result } = renderHook(() => useServerTable({ only: ["rows"] }));

    act(() => result.current.reset());

    expect(lastParams()).toEqual({ tab: "tasks" });
  });

  /* A view is one visit, never a visit per field. */
  it("applyState makes one visit and keeps ?section=", () => {
    page.url =
      "/admin/products?section=history&filter%5Bold%5D=1&sort=name&page=3";

    const { result } = renderHook(() => useServerTable({ only: ["rows"] }));

    act(() =>
      result.current.applyState({
        filter: { search: "lamp", status: "1" },
        perPage: 25,
        sort: "-name",
        tab: { trashed: "without" },
      })
    );

    expect(routerGet).toHaveBeenCalledTimes(1);
    expect(lastParams()).toEqual({
      "filter[search]": "lamp",
      "filter[status]": "1",
      perPage: "25",
      section: "history",
      sort: "-name",
      "tab[trashed]": "without",
    });
  });

  it("applyState clears what the view leaves out and tolerates empty PHP arrays", () => {
    page.url = "/admin/products?sort=name&filter%5Bold%5D=1&tab%5Bx%5D=y";

    const { result } = renderHook(() => useServerTable({ only: ["rows"] }));

    act(() =>
      result.current.applyState({
        filter: [] as never,
        perPage: null,
        sort: null,
        tab: [] as never,
      })
    );

    expect(lastParams()).toEqual({ perPage: "10" });
  });
});
