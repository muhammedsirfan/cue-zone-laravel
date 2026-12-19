import { beforeEach, describe, expect, it } from "vitest";
import {
  clearRecents,
  kindOfPath,
  readRecents,
  recordRecent,
} from "@/lib/recent-items";

const admin = { panel: "admin", userId: 1 } as const;

beforeEach(() => {
  localStorage.clear();
});

describe("recordRecent", () => {
  it("de-duplicates by path and caps at 8", () => {
    for (let index = 1; index <= 10; index += 1) {
      recordRecent(admin, {
        kind: "page",
        title: `Page ${index}`,
        url: `/admin/page-${index}`,
      });
    }
    recordRecent(admin, {
      kind: "page",
      title: "Page 5 renamed",
      url: "/admin/page-5",
    });

    const recents = readRecents(admin);

    expect(recents).toHaveLength(8);
    expect(recents[0]).toMatchObject({
      title: "Page 5 renamed",
      url: "/admin/page-5",
    });
    expect(recents.filter((item) => item.url === "/admin/page-5")).toHaveLength(
      1
    );
    expect(recents.map((item) => item.url)).not.toContain("/admin/page-1");
  });

  it("keeps the newest visit first", () => {
    recordRecent(admin, { kind: "page", title: "A", url: "/admin/a" });
    recordRecent(admin, { kind: "record", title: "B", url: "/admin/b" });

    expect(readRecents(admin).map((item) => item.title)).toEqual(["B", "A"]);
    expect(readRecents(admin)[0].at).toBeTypeOf("number");
  });

  it("is scoped by user and panel", () => {
    recordRecent(admin, { kind: "page", title: "A", url: "/admin/a" });

    expect(readRecents({ panel: "vendor", userId: 1 })).toEqual([]);
    expect(readRecents({ panel: "admin", userId: 2 })).toEqual([]);
    expect(readRecents(admin)).toHaveLength(1);
  });

  it("does not record query strings other than section and view", () => {
    recordRecent(admin, {
      kind: "page",
      title: "Filtered",
      url: "/admin/products?filter[status]=active",
    });
    recordRecent(admin, {
      kind: "page",
      title: "Paged",
      url: "/admin/products?page=3&section=details",
    });

    expect(readRecents(admin)).toEqual([]);
  });

  it("records section and view query strings", () => {
    recordRecent(admin, {
      kind: "record",
      title: "Ada",
      url: "/admin/users/abc?section=security",
    });
    recordRecent(admin, {
      kind: "page",
      title: "Product",
      url: "/admin/products?view=mine",
    });

    expect(readRecents(admin).map((item) => item.url)).toEqual([
      "/admin/products?view=mine",
      "/admin/users/abc?section=security",
    ]);
  });

  it("ignores stored data that is not a recent list", () => {
    localStorage.setItem("x:recent:1:admin", JSON.stringify({ nope: true }));

    expect(readRecents(admin)).toEqual([]);
  });
});

describe("clearRecents", () => {
  it("removes every x:recent key and leaves other keys", () => {
    recordRecent(admin, { kind: "page", title: "A", url: "/admin/a" });
    recordRecent(
      { panel: "vendor", userId: 2 },
      { kind: "page", title: "B", url: "/vendor/b" }
    );
    localStorage.setItem("x:table-density", JSON.stringify("compact"));

    clearRecents();

    expect(localStorage.getItem("x:recent:1:admin")).toBeNull();
    expect(localStorage.getItem("x:recent:2:vendor")).toBeNull();
    expect(localStorage.getItem("x:table-density")).not.toBeNull();
  });
});

describe("kindOfPath", () => {
  it("treats edit and uuid paths as records and everything else as pages", () => {
    expect(kindOfPath("/admin/products")).toBe("page");
    expect(
      kindOfPath("/admin/products/3f2b8c1e-9a4d-4c55-8d0e-1b2c3d4e5f60")
    ).toBe("record");
    expect(
      kindOfPath("/admin/products/3f2b8c1e-9a4d-4c55-8d0e-1b2c3d4e5f60/edit")
    ).toBe("record");
  });
});
