import { beforeEach, describe, expect, it, vi } from "vitest";

const listeners = vi.hoisted(
  () => ({}) as Record<string, (event: unknown) => void>
);

vi.mock("@inertiajs/react", () => ({
  router: {
    on: vi.fn((name: string, handler: (event: unknown) => void) => {
      listeners[name] = handler;

      return () => undefined;
    }),
  },
}));

async function load() {
  vi.resetModules();

  return await import("../navigation-trail");
}

describe("navigation trail", () => {
  beforeEach(() => {
    vi.restoreAllMocks();
    sessionStorage.clear();
  });

  it("pushes drill-down visits", async () => {
    const t = await load();
    t.setPageMeta("/admin/categories", { crumbs: [], title: "Categories" });
    t.recordVisit("/admin/categories");
    t.setPageMeta("/admin/categories/shoes", {
      crumbs: [{ href: "/admin/categories", label: "Categories" }],
      title: "Shoes",
    });
    t.recordVisit("/admin/categories/shoes");
    t.recordVisit("/admin/products/runner");

    expect(t.trailCrumbs("/admin/products/runner", "Runner")).toEqual([
      { href: "/admin/categories", label: "Categories" },
      { href: "/admin/categories/shoes", label: "Shoes" },
      { label: "Runner" },
    ]);
  });

  it("resets on a jump", async () => {
    const t = await load();
    t.setPageMeta("/a", { crumbs: [], title: "A" });
    t.recordVisit("/a");
    t.resetTrail();
    t.recordVisit("/b");

    expect(t.trailCrumbs("/b", "B")).toBeNull();
  });

  it("keeps the trail when a pending reset is cancelled", async () => {
    const t = await load();
    t.setPageMeta("/a", { crumbs: [], title: "A" });
    t.recordVisit("/a");
    t.resetTrail();
    t.cancelTrailReset();
    t.recordVisit("/b");

    expect(t.readTrail()).toHaveLength(2);
  });

  it("cuts back to a revisited path", async () => {
    const t = await load();
    for (const path of ["/a", "/b", "/c"]) {
      t.setPageMeta(path, { crumbs: [], title: path });
      t.recordVisit(path);
    }
    t.recordVisit("/a");

    expect(t.readTrail()).toHaveLength(1);
  });

  it("replaces the top entry on the same path with a new query", async () => {
    const t = await load();
    t.setPageMeta("/p", { crumbs: [], title: "P" });
    t.recordVisit("/p?page=1");
    t.recordVisit("/p?page=2");

    expect(t.readTrail()).toHaveLength(1);
    expect(t.readTrail()[0].url).toMatch(/page=2$/u);
  });

  it("starts fresh after a page without XPage", async () => {
    const t = await load();
    t.setPageMeta("/a", { crumbs: [], title: "A" });
    t.recordVisit("/a");
    t.recordVisit("/b");
    t.recordVisit("/c");

    expect(t.readTrail().map((entry) => entry.path)).toEqual(["/c"]);
  });

  it("falls back when sessionStorage throws", async () => {
    const t = await load();
    vi.spyOn(Storage.prototype, "getItem").mockImplementation(() => {
      throw new Error("blocked");
    });
    vi.spyOn(Storage.prototype, "setItem").mockImplementation(() => {
      throw new Error("blocked");
    });
    t.recordVisit("/a");
    t.recordVisit("/b");

    expect(t.trailCrumbs("/b", "B")).toBeNull();
  });

  it("previousEntry is the entry before the current one", async () => {
    const t = await load();
    t.setPageMeta("/a", { crumbs: [], title: "A" });
    t.recordVisit("/a");
    t.recordVisit("/b");

    expect(t.previousEntry()?.path).toBe("/a");
  });

  it("records replace visits that only fire the success event", async () => {
    const t = await load();
    t.setPageMeta("/list", { crumbs: [], title: "List" });
    t.startNavigationTrail();
    listeners.success({ detail: { page: { url: "/list?filter=x" } } });

    expect(t.readTrail().at(-1)?.url).toBe("/list?filter=x");
  });

  it("cuts back when a declared crumb outside the trail is visited", async () => {
    const t = await load();
    t.setPageMeta("/shoes", {
      crumbs: [{ href: "/categories", label: "Categories" }],
      title: "Shoes",
    });
    t.setPageMeta("/runner", { crumbs: [], title: "Runner" });
    t.recordVisit("/shoes");
    t.recordVisit("/runner");
    t.recordVisit("/categories");

    expect(t.readTrail().map((entry) => entry.path)).toEqual(["/categories"]);
  });

  it("projects the trail for a url without writing it", async () => {
    const t = await load();
    t.setPageMeta("/a", { crumbs: [], title: "A" });
    t.recordVisit("/a");

    expect(t.projectTrail("/b").map((entry) => entry.path)).toEqual([
      "/a",
      "/b",
    ]);
    expect(t.readTrail()).toHaveLength(1);
  });

  it("never records the dashboard", async () => {
    const t = await load();
    t.setPageMeta("/a", { crumbs: [], title: "A" });
    t.recordVisit("/a");
    t.recordVisit("/admin/dashboard");

    expect(t.readTrail()).toEqual([]);
  });

  it("treats only a panel dashboard route as the dashboard", async () => {
    const t = await load();
    t.setPageMeta("/a", { crumbs: [], title: "A" });
    t.recordVisit("/a");
    t.recordVisit("/admin/reports/dashboard");

    expect(t.readTrail().map((entry) => entry.path)).toEqual([
      "/a",
      "/admin/reports/dashboard",
    ]);

    t.recordVisit("/vendor/dashboard");

    expect(t.readTrail()).toEqual([]);
  });

  it("keeps modified clicks from resetting", async () => {
    const t = await load();
    t.setPageMeta("/a", { crumbs: [], title: "A" });
    t.recordVisit("/a");
    t.resetTrailOnPlainClick({
      altKey: false,
      button: 0,
      ctrlKey: false,
      metaKey: true,
      shiftKey: false,
    });
    t.recordVisit("/b");

    expect(t.readTrail()).toHaveLength(2);
  });

  it("caps the page meta map", async () => {
    const t = await load();
    for (let i = 0; i < 60; i += 1) {
      t.setPageMeta(`/p${i}`, { crumbs: [], title: `P${i}` });
    }

    expect(t.readPageMeta("/p0")).toBeUndefined();
    expect(t.readPageMeta("/p59")).toBeDefined();
  });

  it("replaces the create entry when a non-GET visit lands on another path", async () => {
    const t = await load();
    t.setPageMeta("/c", { crumbs: [], title: "C" });
    t.setPageMeta("/c/create", {
      crumbs: [{ href: "/c", label: "C" }],
      title: "New",
    });
    t.recordVisit("/c");
    t.recordVisit("/c/create");
    t.recordVisit("/c/1/edit", "post");

    expect(t.readTrail().map((entry) => entry.path)).toEqual([
      "/c",
      "/c/1/edit",
    ]);
  });

  it("keeps pushing for GET visits", async () => {
    const t = await load();
    t.setPageMeta("/c", { crumbs: [], title: "C" });
    t.setPageMeta("/c/create", {
      crumbs: [{ href: "/c", label: "C" }],
      title: "New",
    });
    t.recordVisit("/c");
    t.recordVisit("/c/create");
    t.recordVisit("/c/1/edit");

    expect(t.readTrail().map((entry) => entry.path)).toEqual([
      "/c",
      "/c/create",
      "/c/1/edit",
    ]);
  });
});
