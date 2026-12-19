import type { RowData } from "@tanstack/react-table";
import { describe, expect, it } from "vitest";
import { getCommonPinningStyles, getPinnedEdge } from "@/lib/data-table";
import type { AppColumn } from "@/lib/table-features";

function fakeColumn(
  pinned: "start" | "end" | false,
  edge: { last?: boolean; first?: boolean } = {}
) {
  return {
    getAfter: () => 12,
    getIsFirstColumn: () => edge.first ?? false,
    getIsLastColumn: () => edge.last ?? false,
    getIsPinned: () => pinned,
    getSize: () => 120,
    getStart: () => 34,
  } as unknown as AppColumn<RowData>;
}

describe("getCommonPinningStyles", () => {
  it("paints a pinned column fully opaque and sticky", () => {
    const styles = getCommonPinningStyles({ column: fakeColumn("start") });

    expect(styles.opacity).toBe(1);
    expect(styles.position).toBe("sticky");
    expect(styles.background).toBe("var(--row-bg, var(--background))");
    expect(styles.insetInlineStart).toBe("34px");
    expect(styles).not.toHaveProperty("left");
  });

  it("anchors an end-pinned column by its trailing offset", () => {
    const styles = getCommonPinningStyles({ column: fakeColumn("end") });

    expect(styles.insetInlineEnd).toBe("12px");
    expect(styles).not.toHaveProperty("right");
  });

  it("flips the edge shadow sign in rtl", () => {
    const column = fakeColumn("start", { last: true });

    expect(
      getCommonPinningStyles({ column, withBorder: true }).boxShadow
    ).toContain("-4px 0");
    expect(
      getCommonPinningStyles({ column, direction: "rtl", withBorder: true })
        .boxShadow
    ).toMatch(/^4px 0/u);
  });
});

describe("getPinnedEdge", () => {
  it("marks the last start-pinned and first end-pinned columns", () => {
    expect(getPinnedEdge(fakeColumn("start", { last: true }))).toBe("start");
    expect(getPinnedEdge(fakeColumn("end", { first: true }))).toBe("end");
  });

  it("leaves inner pinned and unpinned columns unmarked", () => {
    expect(getPinnedEdge(fakeColumn("start"))).toBeUndefined();
    expect(getPinnedEdge(fakeColumn(false, { last: true }))).toBeUndefined();
  });
});
